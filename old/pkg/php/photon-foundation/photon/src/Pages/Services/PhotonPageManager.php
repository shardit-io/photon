<?php

namespace Init\Photon\Pages\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Commands\AppendDocumentBody;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Commands\UpdateDocumentMetadata;
use Init\Photon\Pages\Contracts\PhotonPageDefinition;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Registry\PhotonPageRegistry;
use Init\Photon\Pages\Registry\PhotonPageRuntimeDataRegistry;
use Init\Photon\Pages\Registry\PhotonPageSettingsExtensionRegistry;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Support\PhotonPageRuntime;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\Registry\PhotonDocumentRegistry;
use Init\Photon\Search\Services\PhotonSearchService;
use Init\Photon\Site\Services\PhotonSiteManager;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Support\PhotonLocalizedDocument;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;
use RuntimeException;

class PhotonPageManager
{
    public function __construct(
        protected PhotonDocumentStore $documentStore,
        protected PhotonDocumentRegistry $documentRegistry,
        protected PhotonPageRegistry $pageRegistry,
        protected PhotonPageRuntimeDataRegistry $pageRuntimeDataRegistry,
        protected PhotonPageSettingsExtensionRegistry $pageSettingsExtensionRegistry,
        protected EventSourcedStaticPageRepository $staticPages,
        protected PhotonSiteManager $siteManager,
        protected PhotonSearchService $searchService,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceVersioningBridge $versioningBridge,
        protected CommandBus $commandBus,
        protected YDocSnapshotter $snapshotter,
        protected PhotonLocalizedDocument $localizedDocument,
        protected DocumentBranchDraftStore $branchDrafts,
        protected DocumentAggregateHydrator $aggregates,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function catalog(?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();

        return $this->workspaceContext->run($workspace, function () use ($workspace): array {
            $items = [];

            foreach ($this->staticDocuments($workspace) as $key => $document) {
                $items[] = $this->staticPageRuntime($key, $document)->toCatalogItem();
            }

            foreach ($this->pageRegistry->all() as $page) {
                $items[] = $this->dynamicPageRuntime($page)->toCatalogItem();
            }

            usort(
                $items,
                static fn (array $left, array $right): int => strcmp(
                    (string) ($left['routePattern'] ?? $left['route'] ?? ''),
                    (string) ($right['routePattern'] ?? $right['route'] ?? ''),
                ),
            );

            return $items;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 20, ?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();

        return $this->workspaceContext->run(
            $workspace,
            fn (): array => $this->searchService->search($query, $limit, $workspace),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveByPath(string $path, ?PhotonWorkspace $workspace = null): ?array
    {
        $workspace ??= $this->workspaceContext->current();
        $workspaceState = $this->versioningBridge->describe($workspace);

        return $this->workspaceContext->run($workspace, function () use ($path, $workspace, $workspaceState): ?array {
            $normalizedPath = $this->normalizePath($path);

            if ($this->usesEventSourcedStaticPages($workspace)) {
                $view = $this->staticPages->findViewByPath($normalizedPath);

                if ($view !== null) {
                    $document = $this->staticPages->assemble($view, $this->currentLocale());
                    $runtime = $this->staticPageRuntime((string) $view->page_key, $document);

                    return [
                        'workspace' => $workspaceState['workspace'],
                        'capabilities' => $workspaceState['capabilities'],
                        'page' => $runtime->toCatalogItem(),
                        'document' => $document,
                        'resources' => [],
                        'pageSettings' => $this->resolvePageSettings($runtime),
                        'runtimeData' => $this->resolveRuntimeData($runtime),
                        'site' => $this->siteManager->resolve($workspace),
                    ];
                }
            }

            foreach ($this->staticDocuments($workspace) as $key => $document) {
                if ($this->normalizePath($document->route) !== $normalizedPath) {
                    continue;
                }

                $document = $this->maybeServeEsProfileBody($workspace, $key, $document);
                $runtime = $this->staticPageRuntime($key, $document);

                return [
                    'workspace' => $workspaceState['workspace'],
                    'capabilities' => $workspaceState['capabilities'],
                    'page' => $runtime->toCatalogItem(),
                    'document' => $document,
                    'resources' => [],
                    'pageSettings' => $this->resolvePageSettings($runtime),
                    'runtimeData' => $this->resolveRuntimeData($runtime),
                    'site' => $this->siteManager->resolve($workspace),
                ];
            }

            foreach ($this->pageRegistry->all() as $page) {
                $context = $page->matchesPath($normalizedPath);

                if ($context === null) {
                    continue;
                }

                $storedDocument = $this->documentStore->find($page->key(), workspace: $workspace) ?? $page->fallbackDocument();
                $runtime = $this->dynamicPageRuntime($page, $normalizedPath, $context);

                return [
                    'workspace' => $workspaceState['workspace'],
                    'capabilities' => $workspaceState['capabilities'],
                    'page' => $runtime->toCatalogItem(),
                    'document' => $page->resolveDocument($storedDocument, $context),
                    'resources' => $page->resolveResources($context),
                    'pageSettings' => $this->resolvePageSettings($runtime),
                    'runtimeData' => $this->resolveRuntimeData($runtime),
                    'site' => $this->siteManager->resolve($workspace),
                ];
            }

            return null;
        });
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    public function createStaticPage(
        string $name,
        string $route,
        ?array $payload = null,
        array $pageSettings = [],
        array $site = [],
        ?PhotonWorkspace $workspace = null,
        ?string $expectedHeadRevisionId = null,
        string $commitMessage = 'Create Photon page',
        string $saveMode = 'manual',
        array $actor = [],
        ?string $eventActor = null,
        ?DocumentBodySnapshotInput $bodySnapshot = null,
    ): array {
        $workspace ??= $this->workspaceContext->current();

        return $this->workspaceContext->run($workspace, function () use ($name, $route, $payload, $pageSettings, $site, $bodySnapshot, $workspace, $expectedHeadRevisionId, $commitMessage, $saveMode, $actor, $eventActor): array {
            $normalizedRoute = $this->normalizePath($route);

            $this->assertRouteAvailable($normalizedRoute, workspace: $workspace);

            $key = $this->generateStaticPageKey($normalizedRoute);

            while (
                $this->findStaticDocument($key, $workspace) !== null
                || $this->pageRegistry->find($key) !== null
            ) {
                $key .= '-'.Str::lower(Str::random(4));
            }

            $document = PhotonDocumentData::createFromPayload([
                'id' => 'photon-'.str_replace(':', '-', $key),
                'name' => $name,
                'route' => $normalizedRoute,
                'updatedAt' => $payload['updatedAt'] ?? now()->toISOString(),
                'blocks' => $payload['blocks'] ?? [],
            ]);

            if ($this->usesEventSourcedStaticPages($workspace)) {
                if ($bodySnapshot === null && $document->blocks !== []) {
                    abort(422, 'bodySnapshot is required when creating an event-sourced static page with document blocks.');
                }

                $this->commandBus->dispatch(new CreateDocument(
                    documentId: (string) Str::uuid7(),
                    pageKey: $key,
                    documentPayload: $this->metadataPayload($document),
                    bodyAggregateId: (string) Str::uuid7(),
                    bodyReferenceId: (string) Str::uuid7(),
                    initialBodySnapshot: $bodySnapshot,
                ), $eventActor);

                $savedDocument = $this->staticPages->findByPageKey($key, $bodySnapshot?->locale)
                    ?? throw new RuntimeException('Failed to materialize the static page projection.');
            } else {
                $savedDocument = $this->documentStore->save($key, $document, workspace: $workspace);
            }

            $runtime = $this->staticPageRuntime($key, $savedDocument);
            $this->pageSettingsExtensionRegistry->persist($runtime, $pageSettings);
            $resolvedSite = $this->siteManager->save($site, $workspace);
            // Stamp the page body reference onto the tree node BEFORE the commit
            // so it lands in the same atomic WorkspaceCommitted snapshot as the
            // document (self-guards on profileId + the es_profile_page_refs flag).
            $this->stampPageReference($workspace, $key, $savedDocument);
            $commit = $this->versioningBridge->commitPendingSnapshot(
                $workspace,
                $expectedHeadRevisionId,
                $actor,
                $commitMessage,
                [
                    'saveMode' => $saveMode,
                    'paths' => [
                        'pages/'.$key.'/document',
                        'pages/'.$key.'/settings',
                        'site',
                    ],
                ],
            );

            // Mirror onto the ES shadow only AFTER the tree commit has durably
            // landed (self-guards on profileId + the es_profile_pages flag), so the
            // additive mirror never holds state the source-of-truth tree rejected.
            $this->syncProfileShadowDocument($workspace, $key, $savedDocument, $eventActor);

            $workspaceState = $this->versioningBridge->describe($workspace);

            return [
                'workspace' => $workspaceState['workspace'],
                'capabilities' => $workspaceState['capabilities'],
                'revision' => $commit['revision'] ?? null,
                'page' => $runtime->toCatalogItem(),
                'document' => $savedDocument,
                'resources' => [],
                'pageSettings' => $this->resolvePageSettings($runtime),
                'runtimeData' => $this->resolveRuntimeData($runtime),
                'site' => $resolvedSite,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function savePage(
        string $key,
        PhotonDocumentData $payload,
        array $resources = [],
        array $pageSettings = [],
        array $site = [],
        ?string $path = null,
        ?PhotonWorkspace $workspace = null,
        ?int $expectedAggregateVersion = null,
        ?string $expectedHeadRevisionId = null,
        string $commitMessage = 'Save Photon page',
        string $saveMode = 'manual',
        array $actor = [],
        ?string $eventActor = null,
        ?DocumentBodySnapshotInput $bodySnapshot = null,
    ): array {
        $workspace ??= $this->workspaceContext->current();

        return $this->workspaceContext->run($workspace, function () use ($key, $payload, $resources, $pageSettings, $site, $path, $bodySnapshot, $workspace, $expectedAggregateVersion, $expectedHeadRevisionId, $commitMessage, $saveMode, $actor, $eventActor): array {
            $dynamicPage = $this->pageRegistry->find($key);

            if ($dynamicPage === null) {
                $storedDocument = $this->findStaticDocument($key, $workspace);

                if ($storedDocument === null) {
                    if (str_starts_with($key, 'package:')) {
                        return $this->savePackagedPage(
                            $key,
                            $payload,
                            $pageSettings,
                            $site,
                            $workspace,
                            $expectedHeadRevisionId,
                            $commitMessage,
                            $saveMode,
                            $actor,
                        );
                    }

                    abort(404, 'Photon page not found.');
                }

                $pagePayload = $pageSettings['page'] ?? [];
                $pageName = is_string($pagePayload['name'] ?? null) && trim((string) $pagePayload['name']) !== ''
                    ? trim((string) $pagePayload['name'])
                    : $payload->name;
                $normalizedRoute = $this->normalizePath(
                    is_string($pagePayload['path'] ?? null) && trim((string) $pagePayload['path']) !== ''
                        ? (string) $pagePayload['path']
                        : $payload->route,
                );

                $this->assertRouteAvailable($normalizedRoute, $key, $workspace);

                if ($this->usesEventSourcedStaticPages($workspace)) {
                    $view = $this->staticPages->findViewByPageKey($key);

                    if ($view === null || ! is_string($view->body_ref_id) || trim($view->body_ref_id) === '') {
                        abort(404, 'Photon page not found.');
                    }

                    $submittedDocument = PhotonDocumentData::createFromPayload([
                        ...$payload->toArray(),
                        'name' => $pageName,
                        'route' => $normalizedRoute,
                    ]);

                    $metadataChanged = $this->metadataHasChanged(
                        (array) ($view->document_payload ?? []),
                        $submittedDocument,
                    );

                    if ($metadataChanged) {
                        if (! is_int($expectedAggregateVersion)) {
                            abort(422, 'expectedAggregateVersion is required for static page metadata saves.');
                        }

                        $this->commandBus->dispatch(new UpdateDocumentMetadata(
                            documentId: (string) $view->id,
                            expectedAggregateVersion: $expectedAggregateVersion,
                            documentPayload: $this->metadataPayload($submittedDocument),
                        ), $eventActor);
                    }

                    $bodyAggregateId = $this->staticPages->resolveBodyAggregateId($view);

                    if ($bodySnapshot !== null && is_string($bodyAggregateId) && trim($bodyAggregateId) !== '') {
                        $this->commandBus->dispatch(new AppendDocumentBody(
                            documentId: (string) $view->id,
                            bodyAggregateId: $bodyAggregateId,
                            bodySnapshot: $bodySnapshot,
                        ), $eventActor);
                    }

                    $savedDocument = $bodySnapshot !== null
                        ? ($this->staticPages->findByPageKey($key, $bodySnapshot->locale)
                            ?? throw new RuntimeException('Failed to reload the saved static page projection.'))
                        : $submittedDocument;
                } else {
                    $savedDocument = $this->documentStore->save(
                        $key,
                        PhotonDocumentData::createFromPayload([
                            ...$payload->toArray(),
                            'name' => $pageName,
                            'route' => $normalizedRoute,
                        ]),
                        workspace: $workspace,
                    );
                }

                $runtime = $this->staticPageRuntime($key, $savedDocument);

                $this->pageSettingsExtensionRegistry->persist($runtime, $pageSettings);
                $resolvedSite = $this->siteManager->save($site, $workspace);
                // Stamp the page body reference onto the tree node BEFORE the
                // commit so it lands in the same atomic WorkspaceCommitted
                // snapshot (self-guards on profileId + es_profile_page_refs).
                $this->stampPageReference($workspace, $key, $savedDocument);
                $commit = $this->versioningBridge->commitPendingSnapshot(
                    $workspace,
                    $expectedHeadRevisionId,
                    $actor,
                    $commitMessage,
                    [
                        'saveMode' => $saveMode,
                        'paths' => [
                            'pages/'.$key.'/document',
                            'pages/'.$key.'/settings',
                            'pages/'.$key.'/seo',
                            'site',
                        ],
                    ],
                );

                // Mirror onto the ES shadow only AFTER the tree commit has durably
                // landed (self-guards on profileId + the es_profile_pages flag).
                $this->syncProfileShadowDocument($workspace, $key, $savedDocument, $eventActor);

                $workspaceState = $this->versioningBridge->describe($workspace);

                return [
                    'workspace' => $workspaceState['workspace'],
                    'capabilities' => $workspaceState['capabilities'],
                    'revision' => $commit['revision'] ?? null,
                    'page' => $runtime->toCatalogItem(),
                    'document' => $savedDocument,
                    'resources' => [],
                    'pageSettings' => $this->resolvePageSettings($runtime),
                    'runtimeData' => $this->resolveRuntimeData($runtime),
                    'site' => $resolvedSite,
                    'pages' => $this->catalog($workspace),
                ];
            }

            $normalizedPath = $this->normalizePath((string) $path);
            $context = $dynamicPage->matchesPath($normalizedPath);

            if ($context === null) {
                abort(422, 'A matching page path is required for this Photon template.');
            }

            $storedDocument = $this->documentStore->find($key, workspace: $workspace) ?? $dynamicPage->fallbackDocument();
            $templateToPersist = $dynamicPage->prepareDocumentForSave(
                $storedDocument,
                $payload,
                $context,
            );
            $savedTemplate = $this->documentStore->save($key, $templateToPersist, workspace: $workspace);
            $dynamicPage->persistResources($context, $resources);
            $runtime = $this->dynamicPageRuntime($dynamicPage, $normalizedPath, $context);
            $this->pageSettingsExtensionRegistry->persist($runtime, $pageSettings);
            $resolvedSite = $this->siteManager->save($site, $workspace);
            $commit = $this->versioningBridge->commitPendingSnapshot(
                $workspace,
                $expectedHeadRevisionId,
                $actor,
                $commitMessage,
                [
                    'saveMode' => $saveMode,
                    'paths' => [
                        'pages/'.$key.'/document',
                        'pages/'.$key.'/resources',
                        'pages/'.$key.'/settings',
                        'pages/'.$key.'/seo',
                        'site',
                    ],
                ],
            );
            $workspaceState = $this->versioningBridge->describe($workspace);

            return [
                'workspace' => $workspaceState['workspace'],
                'capabilities' => $workspaceState['capabilities'],
                'revision' => $commit['revision'] ?? null,
                'page' => $runtime->toCatalogItem(),
                'document' => $dynamicPage->resolveDocument($savedTemplate, $context),
                'resources' => $dynamicPage->resolveResources($context),
                'pageSettings' => $this->resolvePageSettings($runtime),
                'runtimeData' => $this->resolveRuntimeData($runtime),
                'site' => $resolvedSite,
                'pages' => $this->catalog($workspace),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $pageSettings
     * @param  array<string, mixed>  $site
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    protected function savePackagedPage(
        string $key,
        PhotonDocumentData $payload,
        array $pageSettings,
        array $site,
        PhotonWorkspace $workspace,
        ?string $expectedHeadRevisionId,
        string $commitMessage,
        string $saveMode,
        array $actor,
    ): array {
        $runtime = new PhotonPageRuntime(
            key: $key,
            name: $payload->name,
            description: null,
            group: 'Package pages',
            kind: 'page',
            route: $payload->route,
            routePattern: $payload->route,
            navigationRoute: $payload->route,
            canOpen: true,
            canDuplicate: false,
            isDynamic: false,
        );

        $this->pageSettingsExtensionRegistry->persist($runtime, $pageSettings);
        $resolvedSite = $this->siteManager->save($site, $workspace);
        $commit = $this->versioningBridge->commitPendingSnapshot(
            $workspace,
            $expectedHeadRevisionId,
            $actor,
            $commitMessage,
            [
                'saveMode' => $saveMode,
                'paths' => [
                    'pages/'.$key.'/settings',
                    'site',
                ],
            ],
        );
        $workspaceState = $this->versioningBridge->describe($workspace);

        return [
            'workspace' => $workspaceState['workspace'],
            'capabilities' => $workspaceState['capabilities'],
            'revision' => $commit['revision'] ?? null,
            'page' => $runtime->toCatalogItem(),
            'document' => $payload,
            'resources' => [],
            'pageSettings' => $this->resolvePageSettings($runtime),
            'runtimeData' => $this->resolveRuntimeData($runtime),
            'site' => $resolvedSite,
            'pages' => $this->catalog($workspace),
        ];
    }

    /**
     * @return array<string, PhotonDocumentData>
     */
    protected function staticDocuments(?PhotonWorkspace $workspace = null): array
    {
        $dynamicKeys = array_map(
            static fn (PhotonPageDefinition $page): string => $page->key(),
            $this->pageRegistry->all(),
        );

        $documents = $this->documentStore->all(workspace: $workspace);

        if ($workspace !== null && $this->usesEventSourcedStaticPages($workspace)) {
            $eventSourced = $this->staticPages->all();
            $shadowedRoutes = [];

            foreach ($eventSourced as $document) {
                $shadowedRoutes[$document->route] = true;
            }

            foreach ($documents as $key => $document) {
                if (! isset($eventSourced[$key]) && ! isset($shadowedRoutes[$document->route])) {
                    $eventSourced[$key] = $document;
                }
            }

            $documents = $eventSourced;
        }

        return array_filter(
            $documents,
            static fn (PhotonDocumentData $document, string $key): bool => ! in_array($key, $dynamicKeys, true)
                && ! str_starts_with($key, 'site:'),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    protected function staticPageRuntime(
        string $key,
        PhotonDocumentData $document,
    ): PhotonPageRuntime {
        return new PhotonPageRuntime(
            key: $key,
            name: $document->name,
            description: null,
            group: 'Pages',
            kind: 'page',
            route: $document->route,
            routePattern: $document->route,
            navigationRoute: $document->route,
            canOpen: true,
            canDuplicate: true,
            isDynamic: false,
        );
    }

    protected function dynamicPageRuntime(
        PhotonPageDefinition $page,
        ?string $path = null,
        array $context = [],
    ): PhotonPageRuntime {
        $item = $page->toCatalogItem();

        return new PhotonPageRuntime(
            key: (string) $item['key'],
            name: (string) $item['name'],
            description: isset($item['description']) ? (string) $item['description'] : null,
            group: isset($item['group']) ? (string) $item['group'] : null,
            kind: (string) $item['kind'],
            route: $path ?? (string) ($item['route'] ?? $item['routePattern'] ?? ''),
            routePattern: (string) ($item['routePattern'] ?? $item['route'] ?? ''),
            navigationRoute: isset($item['navigationRoute']) ? (string) $item['navigationRoute'] : null,
            canOpen: (bool) ($item['canOpen'] ?? false),
            canDuplicate: (bool) ($item['canDuplicate'] ?? false),
            isDynamic: true,
            definition: $page,
            context: $context,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolvePageSettings(PhotonPageRuntime $page): array
    {
        $scopes = $this->resolvePageSettingScopes($page);
        $settings = [];

        foreach ($scopes as $scope) {
            $settings[$scope] = $this->resolveBasePageSettings($page, $scope);
        }

        foreach ($this->pageSettingsExtensionRegistry->resolve($page, $scopes) as $scope => $scopeSettings) {
            $settings[$scope] = [
                ...($settings[$scope] ?? []),
                ...(is_array($scopeSettings) ? $scopeSettings : []),
            ];
        }

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveRuntimeData(PhotonPageRuntime $page): array
    {
        return $this->pageRuntimeDataRegistry->resolve($page);
    }

    /**
     * @return array<int, string>
     */
    protected function resolvePageSettingScopes(PhotonPageRuntime $page): array
    {
        if (! $page->isDynamic) {
            return ['page'];
        }

        $scopes = ['template'];

        if ($page->route !== $page->routePattern) {
            $scopes[] = 'record';
        }

        return $scopes;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveBasePageSettings(PhotonPageRuntime $page, string $scope): array
    {
        return match ($scope) {
            'page' => [
                'name' => $page->name,
                'path' => $page->route,
            ],
            'template' => [
                'name' => $page->name,
                'pathPattern' => $page->routePattern,
                'currentPath' => $page->route,
            ],
            'record' => [
                'path' => $page->route,
            ],
            default => [],
        };
    }

    protected function normalizePath(?string $path): string
    {
        $normalized = trim((string) $path);

        if ($normalized === '' || $normalized === '/') {
            return '/';
        }

        $normalized = '/'.ltrim($normalized, '/');

        return rtrim($normalized, '/') ?: '/';
    }

    protected function generateStaticPageKey(string $route): string
    {
        if ($route === '/') {
            return 'home';
        }

        $slug = Str::of($route)
            ->replace('/', ':')
            ->replaceMatches('/[^A-Za-z0-9:]+/', '-')
            ->trim(':-')
            ->lower()
            ->value();

        return 'page:'.$slug;
    }

    protected function assertRouteAvailable(
        string $route,
        ?string $exceptKey = null,
        ?PhotonWorkspace $workspace = null,
    ): void {
        foreach ($this->staticDocuments($workspace) as $key => $document) {
            if ($exceptKey === $key) {
                continue;
            }

            if ($this->normalizePath($document->route) === $route) {
                throw new RuntimeException('Photon page route is already reserved.');
            }
        }

        foreach ($this->pageRegistry->all() as $page) {
            if ($exceptKey === $page->key()) {
                continue;
            }

            if ($page->matchesPath($route) !== null) {
                throw new RuntimeException('Photon page route is already reserved.');
            }
        }
    }

    private function usesEventSourcedStaticPages(PhotonWorkspace $workspace): bool
    {
        return ! $this->versioningBridge->usesProfileVersioning($workspace) && $workspace->isDefault();
    }

    private function findStaticDocument(string $key, PhotonWorkspace $workspace): ?PhotonDocumentData
    {
        if ($this->usesEventSourcedStaticPages($workspace)) {
            return $this->staticPages->findByPageKey($key)
                ?? $this->documentStore->find($key, workspace: $workspace);
        }

        return $this->documentStore->find($key, workspace: $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    private function metadataPayload(PhotonDocumentData $document): array
    {
        return [
            ...$document->toArray(),
            'blocks' => [],
        ];
    }

    /**
     * A1/P3b+P4a — additive event-sourced shadow for a profile-workspace page save.
     *
     * Best-effort wrapper around {@see reconcileProfileBody}: it MUST NOT break the
     * user's save, which has already committed to the tree, so any failure is
     * reported and swallowed. Gated behind `photon.es_profile_pages` (the save-time
     * flag); the backfill command drives the same reconcile flag-agnostically.
     */
    private function syncProfileShadowDocument(
        PhotonWorkspace $workspace,
        string $key,
        PhotonDocumentData $document,
        ?string $eventActor,
    ): void {
        if ($workspace->profileId === null || ! (bool) config('photon.es_profile_pages', false)) {
            return;
        }

        try {
            $this->reconcileProfileBody($workspace, $key, $document, $eventActor);
            // A1/P4-profile live-save reconcile (Option A) — after the shadow body is
            // mirrored, additively record THIS branch's edit as an ES branch draft so
            // editing flows through the versioned aggregate. Flag-gated, non-main
            // only, barrier-safe (post-commit, never nested in the tree-commit tx).
            $this->maybeRecordBranchDraft($workspace, $key, $document, $eventActor);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * A1/P4-profile live-save reconcile (Option A — additive dark branch-draft).
     *
     * After {@see reconcileProfileBody} has provisioned the derived-identity shadow
     * Document (with a published body reference), additively record the just-saved
     * profile-branch edit as an ES BRANCH DRAFT — the same barrier-free
     * SaveDocumentDraft path the Document Bar uses, scoped to
     * `branch:{profileId}:{branch}`. This makes live editing (not only the Document
     * Bar) flow through the versioned aggregate and is the missing PRODUCER for the
     * dormant `es_profile_branch_serve` read switch.
     *
     * Strictly additive and DARK: the tree commit stays authoritative and the branch
     * draft is never served until that read switch is independently flipped. Runs
     * POST tree-commit inside {@see syncProfileShadowDocument}'s best-effort wrapper,
     * so it never nests the Document append in the WorkspaceCommitted transaction
     * (the redis/outbox barrier constraint). Excludes `main` (which goes live via the
     * tree commit, so it has no draft/publish gate). The body rides `es_draft_body`
     * (provisionDraftBody self-gates: off → a metadata-only branch draft).
     */
    private function maybeRecordBranchDraft(
        PhotonWorkspace $workspace,
        string $key,
        PhotonDocumentData $document,
        ?string $eventActor,
    ): void {
        if ($workspace->profileId === null
            || $workspace->branch === 'main'
            || ! (bool) config('photon.es_profile_pages', false)
            || ! (bool) config('photon.es_profile_branch_draft', false)) {
            return;
        }

        $documentId = ProfileShadowDocument::documentId($workspace->profileId, $key);

        // The expected version is read from the event store (the hydrator replays
        // synchronously-written events), not the projected DocumentView, so the
        // reconcile that just bumped this aggregate in the SAME call (CreateDocument /
        // UpdateDocumentMetadata) cannot cause a SELF-inflicted ConcurrencyException.
        // It does NOT immunise against a CONCURRENT writer (another branch / an
        // overlapping save bumps the shared live version too): such a race throws a
        // ConcurrencyException that syncProfileShadowDocument's best-effort wrapper
        // swallows, so the branch draft is simply skipped for that save and the next
        // save on the branch converges. Acceptable while dark (the tree commit is the
        // authoritative source and already durable); a catch-and-retry-once hardening
        // is a TODO for when es_profile_branch_serve is flipped on. A missing
        // aggregate means the reconcile did not provision the shadow — skip likewise.
        $aggregate = $this->aggregates->load($documentId);

        if (! $aggregate->exists()) {
            return;
        }

        $this->commandBus->dispatch(new SaveDocumentDraft(
            documentId: $documentId,
            documentPayload: $this->metadataPayload($document),
            expectedAggregateVersion: $aggregate->version(),
            scopeId: DocumentBranchDraftStore::scopeId($workspace->profileId, $workspace->branch),
            releaseId: null,
            bodySnapshot: $this->encodeBodyInput($document),
        ), $eventActor);
    }

    /**
     * Mirror a profile page's metadata onto a derived-identity Document aggregate
     * AND reconcile its body onto the linked DocumentBody aggregate, so the profile
     * builder gains per-page history + `metadataBaseline.documentId` and (with
     * `es_profile_body`) the body can serve from ES. First touch provisions the
     * aggregate (published baseline + body link + initial body snapshot); later
     * touches append a metadata update and/or a fresh body snapshot. The body is
     * synthesized server-side from the same blocks committed to the tree
     * ({@see buildShadowBodyInput}) — only the publish branch ('main') touches the
     * published surface; identical content dedups (no duplicate body event).
     *
     * Flag-agnostic and throwing (the save path wraps it best-effort; the backfill
     * command surfaces failures). With `$dryRun` it computes the would-be action
     * without dispatching. Returns the headline action: `created` | `updated` |
     * `unchanged` | `skipped`.
     */
    public function reconcileProfileBody(
        PhotonWorkspace $workspace,
        string $key,
        PhotonDocumentData $document,
        ?string $eventActor = null,
        bool $dryRun = false,
    ): string {
        if ($workspace->profileId === null) {
            return 'skipped';
        }

        $documentId = ProfileShadowDocument::documentId($workspace->profileId, $key);
        $metadata = $this->metadataPayload($document);
        $view = DocumentView::query()->find($documentId);

        if ($view === null) {
            if (! $dryRun) {
                $this->commandBus->dispatch(new CreateDocument(
                    documentId: $documentId,
                    pageKey: ProfileShadowDocument::pageKey($workspace->profileId, $key),
                    documentPayload: $metadata,
                    bodyAggregateId: (string) Str::uuid7(),
                    bodyReferenceId: (string) Str::uuid7(),
                    initialBodySnapshot: $this->buildShadowBodyInput($workspace, $document),
                ), $eventActor);
            }

            return 'created';
        }

        $metadataChanged = $this->metadataHasChanged((array) ($view->document_payload ?? []), $document);
        $bodyAggregateId = trim((string) ($view->body_aggregate_id ?? ''));
        $bodyInput = $this->buildShadowBodyInput($workspace, $document);
        // Skip the body dispatch when content is unchanged so the handler never
        // does a wasteful blob write+delete on a metadata-only save.
        $bodyChanged = $bodyAggregateId !== '' && $bodyInput !== null && $this->shadowBodyChanged($bodyAggregateId, $bodyInput);

        if (! $dryRun) {
            if ($metadataChanged) {
                $this->commandBus->dispatch(new UpdateDocumentMetadata(
                    documentId: $documentId,
                    expectedAggregateVersion: (int) ($view->aggregate_version ?? 0),
                    documentPayload: $metadata,
                ), $eventActor);
            }

            if ($bodyChanged) {
                $this->commandBus->dispatch(new AppendDocumentBody(
                    documentId: $documentId,
                    bodyAggregateId: $bodyAggregateId,
                    bodySnapshot: $bodyInput,
                ), $eventActor);
            }
        }

        return ($metadataChanged || $bodyChanged) ? 'updated' : 'unchanged';
    }

    /**
     * Reconcile EVERY published profile page's body (the profile's main-branch
     * static documents) onto the ES shadow — the engine behind the
     * `photon:profile-body:reconcile` backfill. Enumerates AND reconciles from the
     * SAME main-branch projection ({@see staticDocuments}), so the target set and
     * the reconciled body are always consistent: `main` is the published surface
     * the shadow mirrors, and dynamic pages (no static body) are excluded. Per-page
     * failures are reported and recorded as `error` without aborting the rest;
     * because each reconcile is idempotent (checksum dedup), simply re-running the
     * command converges any page left partially reconciled by a mid-flight failure.
     *
     * @return array<string, string> page key => action (created|updated|unchanged|error)
     */
    public function backfillProfileBodies(string $profileId, bool $dryRun = false): array
    {
        $workspace = new PhotonWorkspace(profileId: $profileId, branch: 'main');

        return $this->workspaceContext->run($workspace, function () use ($workspace, $dryRun): array {
            $results = [];

            foreach ($this->staticDocuments($workspace) as $key => $document) {
                $key = (string) $key;

                try {
                    $results[$key] = $this->reconcileProfileBody($workspace, $key, $document, dryRun: $dryRun);
                } catch (\Throwable $exception) {
                    report($exception);
                    $results[$key] = 'error';
                }
            }

            return $results;
        });
    }

    /**
     * Backfill the page REFERENCE onto every published profile page's tree node —
     * the drop-readiness pass that complements {@see backfillProfileBodies}. The
     * body backfill only touches the ES shadow; this additionally stamps the
     * `bodyRef` sibling onto the tree so the serve is uniformly reference-driven
     * and no page is left without a reference before the embedded-blocks drop.
     *
     * For each main-branch static page it (1) reconciles the body onto the shadow
     * (so the reference points at real content), (2) builds the reference, and
     * (3) stamps it onto the tree node when missing or stale; a SINGLE tree
     * revision is then committed per profile carrying all the stamps (none is
     * committed when nothing changed, so re-runs are no-ops). Flag-agnostic (an
     * operator runs it to prepare a profile before the drop) and idempotent.
     * `--dry-run` reports the plan without dispatching, stamping, or committing.
     *
     * @return array<string, string> page key => action (stamped|unchanged|skipped|error)
     */
    public function backfillProfileReferences(string $profileId, bool $dryRun = false, bool $dropEmbedded = false): array
    {
        $workspace = new PhotonWorkspace(profileId: $profileId, branch: 'main');

        return $this->workspaceContext->run($workspace, function () use ($workspace, $dryRun, $dropEmbedded): array {
            try {
                $state = $this->versioningBridge->describe($workspace);
                $head = is_string($state['revision']['id'] ?? null) ? $state['revision']['id'] : null;

                $results = [];
                // Path => true for every tree path this run mutated (a bodyRef stamp
                // and/or a document blocks strip); the single commit carries them all.
                $mutatedPaths = [];

                foreach ($this->staticDocuments($workspace) as $key => $document) {
                    $key = (string) $key;

                    try {
                        // Ensure the shadow body exists so the reference points at
                        // real content (idempotent — checksum dedup skips unchanged
                        // bodies).
                        $this->reconcileProfileBody($workspace, $key, $document, dryRun: $dryRun);

                        $reference = $this->buildPageReference($workspace, $key, $document);

                        if ($reference === null) {
                            // Empty body (or, n/a on the main backfill, an
                            // off-branch save) — nothing to reference. A page already
                            // drop-stripped lands here too (its embedded blocks are
                            // gone), so a re-run is a no-op that leaves the prior
                            // reference + the ES body intact.
                            $results[$key] = 'skipped';

                            continue;
                        }

                        $actions = [];

                        if (! $this->pageReferenceMatches($workspace, $key, $reference)) {
                            if (! $dryRun) {
                                $this->versioningBridge->putValue($workspace, 'page-ref:'.$key, $reference);
                            }

                            $mutatedPaths['pages/'.$key.'/bodyRef'] = true;
                            $actions[] = 'stamped';
                        }

                        // P3c (drop) — physically remove the embedded blocks once the
                        // shadow body is confirmed to hold this page's content for the
                        // locale, so the tree node carries only the reference. Guarded
                        // by canStripEmbeddedBlocks so a page ES cannot serve (parity
                        // unconfirmed, or multi-locale) is never stripped.
                        if ($dropEmbedded && $this->canStripEmbeddedBlocks($workspace, $key, $document, $reference)) {
                            if (! $dryRun) {
                                $this->stripEmbeddedBlocks($workspace, $key, $document);
                            }

                            $mutatedPaths['pages/'.$key.'/document'] = true;
                            $actions[] = 'stripped';
                        }

                        $results[$key] = $actions === [] ? 'unchanged' : implode('+', $actions);
                    } catch (\Throwable $exception) {
                        report($exception);
                        $results[$key] = 'error';
                    }
                }

                if (! $dryRun && $mutatedPaths !== []) {
                    // Commit one tree revision carrying every stamp/strip, against the
                    // head captured before the loop. Best-effort: a concurrent save
                    // that moves the head makes this throw (idempotent re-run
                    // converges); the authoritative head check is in commitWorkspace.
                    $this->versioningBridge->commitPendingSnapshot(
                        $workspace,
                        $head,
                        ['id' => 'system:profile-references-backfill'],
                        $dropEmbedded ? 'Backfill page references (drop embedded bodies)' : 'Backfill page references',
                        [
                            'saveMode' => 'system',
                            'paths' => array_keys($mutatedPaths),
                        ],
                    );
                }

                return $results;
            } finally {
                // Drop any pending snapshot for this scope so a failed commit
                // (e.g. a head mismatch, which clears nothing) never leaves a dirty
                // stamp in the long-lived bridge cache for an in-process retry — or
                // a dry-run followed by a real run — to reuse.
                $this->versioningBridge->forget($workspace);
            }
        });
    }

    /**
     * True when the tree node already carries a reference equivalent to the
     * freshly built one (same shadow + same pinned content), so the backfill can
     * skip the stamp and a re-run is a no-op. Compares the load-bearing fields
     * only (documentId + checksum + locale); `pinnedVersion` is a
     * non-authoritative hint that may legitimately lag.
     *
     * @param  array<string, mixed>  $reference
     */
    private function pageReferenceMatches(PhotonWorkspace $workspace, string $key, array $reference): bool
    {
        $existing = $this->versioningBridge->getValue($workspace, 'page-ref:'.$key);

        if (! is_array($existing)) {
            return false;
        }

        foreach (['documentId', 'checksum', 'locale'] as $field) {
            if (($existing[$field] ?? null) !== ($reference[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * P3c (drop) — true when a page's embedded blocks can be SAFELY dropped from
     * the tree node so it carries only the reference:
     *
     * - ALL four ES flags must be on. The strip is coupled to the serve path: a
     *   stripped node is only served from ES when `es_profile_tree_refs_only` AND
     *   `es_profile_body` AND `es_profile_pages` are on (see {@see maybeServeEsProfileBody}),
     *   and the reference it strips behind is only meaningful with `es_profile_page_refs`.
     *   Stripping with any of them off would render the page blank.
     * - the page must actually carry embedded blocks for the current locale (an
     *   already-stripped page has nothing to drop);
     * - the CANONICAL (un-projected) blocks must not localize any leaf to a locale
     *   OTHER than the current one — a single shared blocks array carries every
     *   locale's i18n leaves, and the shadow body only reconciles the current
     *   locale, so dropping the array would orphan another locale whose body ES has
     *   not stored. (We read the canonical document, NOT the locale-projected
     *   `$document` the backfill iterates — projection collapses every i18n marker
     *   to a scalar, which would make this guard a no-op; those multi-locale pages
     *   keep their embedded blocks for a later, multi-locale-aware slice.)
     * - the shadow DocumentBody must already hold a snapshot whose checksum matches
     *   the freshly built reference for the current locale — never strip what ES
     *   cannot serve. On the first reconcile the projection may lag the dispatch, so
     *   the parity is unconfirmed and the strip waits for a subsequent run.
     *
     * @param  array<string, mixed>  $reference
     */
    private function canStripEmbeddedBlocks(PhotonWorkspace $workspace, string $key, PhotonDocumentData $document, array $reference): bool
    {
        foreach (['es_profile_pages', 'es_profile_body', 'es_profile_page_refs', 'es_profile_tree_refs_only'] as $flag) {
            if (! (bool) config('photon.'.$flag, false)) {
                return false;
            }
        }

        $blocks = $document->toArray()['blocks'] ?? [];

        if (! is_array($blocks) || $blocks === []) {
            return false;
        }

        $locale = $this->currentLocale();

        // Scan the CANONICAL blocks (markers intact) — the backfill's $document is
        // already projected to the current locale, so its markers are gone.
        foreach ($this->embeddedBlockLocales($this->canonicalBlocks($workspace, $key)) as $referencedLocale) {
            if ($referencedLocale !== $locale) {
                return false;
            }
        }

        $referenceChecksum = is_string($reference['checksum'] ?? null) && trim($reference['checksum']) !== ''
            ? $reference['checksum']
            : null;
        $documentId = is_string($reference['documentId'] ?? null) && trim($reference['documentId']) !== ''
            ? $reference['documentId']
            : null;

        if ($referenceChecksum === null || $documentId === null) {
            return false;
        }

        $view = DocumentView::query()->find($documentId);

        if ($view === null) {
            return false;
        }

        $bodyView = DocumentBodyView::query()->find($view->body_aggregate_id);
        $snapshots = is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [];
        $storedChecksum = is_string($snapshots[$locale]['checksum'] ?? null) ? $snapshots[$locale]['checksum'] : null;

        return $storedChecksum !== null && $storedChecksum === $referenceChecksum;
    }

    /**
     * Drop a page's embedded blocks from the tree node by re-saving the document
     * with an empty block list for the current locale; the pending write is carried
     * by the single backfill commit. Metadata (route/name/seo) stays embedded — only
     * the body moves to ES. `mergeDocumentForLocale` with empty incoming blocks
     * clears the shared blocks array (preserving localized metadata leaves exactly
     * as a normal save would); {@see canStripEmbeddedBlocks} has already refused any
     * page that localizes blocks to another locale, so no locale is orphaned. This
     * routes through the same workspace-snapshot write as every profile save — not a
     * direct Eloquent write.
     */
    private function stripEmbeddedBlocks(PhotonWorkspace $workspace, string $key, PhotonDocumentData $document): void
    {
        $this->documentStore->save(
            $key,
            PhotonDocumentData::createFromPayload([
                ...$document->toArray(),
                'blocks' => [],
            ]),
            workspace: $workspace,
        );
    }

    /**
     * The page's CANONICAL (markers-intact, un-projected) block list, read from the
     * committed/pending tree snapshot via the versioning bridge and canonicalized
     * exactly as {@see PhotonDocumentStore::all()} does — but WITHOUT the
     * locale-projection that collapses i18n markers. Used by the multi-locale strip
     * guard so it sees every locale's leaves. Returns [] when unreadable.
     *
     * @return array<int|string, mixed>
     */
    private function canonicalBlocks(PhotonWorkspace $workspace, string $key): array
    {
        $stored = $this->versioningBridge->getValue($workspace, 'document:'.$key);

        if (! is_array($stored)) {
            return [];
        }

        $canonical = $this->localizedDocument->canonicalizeDocument($stored) ?? $stored;
        $blocks = $canonical['blocks'] ?? [];

        return is_array($blocks) ? $blocks : [];
    }

    /**
     * Collect the set of locales any i18n-localized leaf inside the given blocks
     * resolves values for. An empty set means the blocks carry no localized content
     * (single-locale, safe to drop). Mirrors the `__wbLocalizedValue` marker shape
     * {@see PhotonLocalizedDocument} writes.
     *
     * @param  array<int|string, mixed>  $blocks
     * @return array<int, string>
     */
    private function embeddedBlockLocales(array $blocks): array
    {
        $locales = [];
        $this->collectLocalizedLeafLocales($blocks, $locales);

        return array_values(array_unique($locales));
    }

    /**
     * @param  array<int, string>  $locales
     */
    private function collectLocalizedLeafLocales(mixed $node, array &$locales): void
    {
        if (! is_array($node)) {
            return;
        }

        if (($node['__wbLocalizedValue'] ?? null) === true && is_array($node['values'] ?? null)) {
            foreach (array_keys($node['values']) as $localeKey) {
                if (is_string($localeKey) && trim($localeKey) !== '') {
                    $locales[] = strtolower(trim($localeKey));
                }
            }

            return;
        }

        foreach ($node as $child) {
            $this->collectLocalizedLeafLocales($child, $locales);
        }
    }

    /**
     * Synthesize a server-side body snapshot input from a freshly-saved profile
     * document's blocks, so the shadow DocumentBody aggregate mirrors the same
     * content that now lives in the tree. Returns null when there is nothing to
     * reconcile onto the PUBLISHED shadow body:
     *
     * - an empty body (the aggregate keeps its provisioned-but-empty body view); or
     * - an off-publish-branch save. The shadow Document is the published-page
     *   mirror; only the publish branch ('main') reconciles onto its published
     *   locale_snapshots. Feature-branch edits are drafts and must not overwrite
     *   the published body (branch-scoped bodies are a later, DocumentBranchDraft
     *   slice — see ADR-0017).
     */
    private function buildShadowBodyInput(PhotonWorkspace $workspace, PhotonDocumentData $document): ?DocumentBodySnapshotInput
    {
        // The published shadow body mirrors ONLY the publish branch ('main'); other
        // branches keep their edits in their own branch draft body (see
        // {@see maybeRecordBranchDraft} / {@see encodeBodyInput}), never on the shared
        // published surface.
        if ($workspace->branch !== 'main') {
            return null;
        }

        return $this->encodeBodyInput($document);
    }

    /**
     * Synthesize a server-side body snapshot from a document's blocks (the same
     * byte-identical encoding the client produces), or null for an empty/blockless
     * body. Branch-agnostic — {@see buildShadowBodyInput} adds the main-only guard for
     * the published shadow body, while the branch-draft producer encodes any branch's
     * blocks for that branch's draft body.
     */
    private function encodeBodyInput(PhotonDocumentData $document): ?DocumentBodySnapshotInput
    {
        $blocks = $document->toArray()['blocks'] ?? [];

        if (! is_array($blocks) || $blocks === []) {
            return null;
        }

        /** @var array<int, array<string, mixed>> $blocks */
        return DocumentBodySnapshotInput::fromServerSnapshot(
            $this->currentLocale(),
            $this->snapshotter->encodeBlocks($blocks),
        );
    }

    /**
     * True when the server-synthesized body differs from the shadow's current
     * published snapshot for this locale. Lets the reconcile skip the dispatch
     * (and the handler's blob write+delete) when the body content is unchanged.
     */
    private function shadowBodyChanged(string $bodyAggregateId, DocumentBodySnapshotInput $input): bool
    {
        $bodyView = DocumentBodyView::query()->find($bodyAggregateId);
        $snapshots = is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [];
        $previous = is_array($snapshots[$input->locale] ?? null) ? $snapshots[$input->locale] : [];
        $previousChecksum = is_string($previous['checksum'] ?? null) ? $previous['checksum'] : null;

        return $previousChecksum !== hash('sha256', (string) $input->serverSnapshotContents);
    }

    /**
     * A1/P3c (write-side) — additively stamp a page body REFERENCE onto the tree
     * node as a sibling of the embedded document, so the profile tree carries a
     * durable pointer to the event-sourced shadow Document/DocumentBody. The
     * embedded body stays authoritative (the reference is dormant — nothing
     * serves from it yet); this is the precondition for cutting the node to a
     * reference and reading the body from ES. Best-effort: it MUST NOT break the
     * user's save, so any failure is reported and swallowed. Gated behind BOTH
     * `es_profile_pages` (the shadow the reference points at only exists when the
     * save-path reconcile runs) and `es_profile_page_refs`.
     */
    private function stampPageReference(PhotonWorkspace $workspace, string $key, PhotonDocumentData $document): void
    {
        if ($workspace->profileId === null
            || ! (bool) config('photon.es_profile_pages', false)
            || ! (bool) config('photon.es_profile_page_refs', false)) {
            return;
        }

        try {
            $reference = $this->buildPageReference($workspace, $key, $document);

            if ($reference !== null) {
                // Sibling key (page-ref:{key} -> ['pages', key, 'bodyRef']) lands
                // in the pending snapshot; the existing commitPendingSnapshot
                // then commits {document, bodyRef} together in one
                // WorkspaceCommitted.
                $this->versioningBridge->putValue($workspace, 'page-ref:'.$key, $reference);

                return;
            }

            // No reference to stamp — the body is empty, or this is an
            // off-publish-branch save. On the publish branch ('main'), clear any
            // PRIOR sibling so a page whose body was emptied never keeps a
            // reference to gone content (the node stays consistent with its
            // body). Off-branch saves target a separate branch tree, so they
            // must not touch main's reference. The clear writes an empty marker
            // ([]) the future ref-aware serve treats as "no reference" (it must
            // re-validate by checksum regardless — a ref is only honoured when
            // its checksum still matches the served body, never trusted blindly).
            if ($workspace->branch === 'main') {
                $existing = $this->versioningBridge->getValue($workspace, 'page-ref:'.$key);

                if (is_array($existing) && $existing !== []) {
                    $this->versioningBridge->putValue($workspace, 'page-ref:'.$key, []);
                }
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Build the page body reference recorded on the tree node. Returns null when
     * there is nothing to reference onto the PUBLISHED shadow — an off-publish
     * branch save (only 'main' mirrors the published body, mirroring
     * {@see buildShadowBodyInput}) or an empty body. The reference is pinned by
     * the body CONTENT checksum (the enforceable invariant the read path can
     * verify against the head DocumentBody snapshot); `pinnedVersion` carries the
     * shadow Document's metadata version as a forward-compat hint (the ES read
     * path is head-only today, so the checksum — not the version — is what a
     * future ref-aware serve gates on). On a first-ever save the shadow does not
     * exist yet (it is provisioned post-commit by {@see syncProfileShadowDocument}),
     * so bodyAggregateId/bodyRefId/pinnedVersion are null until the next save.
     *
     * @return array<string, mixed>|null
     */
    private function buildPageReference(PhotonWorkspace $workspace, string $key, PhotonDocumentData $document): ?array
    {
        if ($workspace->profileId === null || $workspace->branch !== 'main') {
            return null;
        }

        $blocks = $document->toArray()['blocks'] ?? [];

        if (! is_array($blocks) || $blocks === []) {
            return null;
        }

        /** @var array<int, array<string, mixed>> $blocks */
        $documentId = ProfileShadowDocument::documentId($workspace->profileId, $key);
        $view = DocumentView::query()->find($documentId);

        return [
            'documentId' => $documentId,
            'bodyAggregateId' => is_string($view?->body_aggregate_id) && trim($view->body_aggregate_id) !== ''
                ? $view->body_aggregate_id
                : null,
            'bodyRefId' => is_string($view?->body_ref_id) && trim($view->body_ref_id) !== ''
                ? $view->body_ref_id
                : null,
            'pinnedVersion' => $view !== null ? (int) ($view->aggregate_version ?? 0) : null,
            'locale' => $this->currentLocale(),
            'checksum' => hash('sha256', $this->snapshotter->encodeBlocks($blocks)),
        ];
    }

    /**
     * A1/P4b + P3c-read — guarded ES body serve. When `es_profile_body` is on,
     * serve a profile page's body from its event-sourced shadow `DocumentBody`
     * instead of the tree, but ONLY when it matches the published content.
     *
     * The gate is REFERENCE-DRIVEN when the tree node carries a `bodyRef`
     * (P3c write-side): resolve the shadow by the stored `documentId` and serve
     * the ES body only when its stored snapshot checksum equals the reference's
     * pinned checksum for the current locale. This is content-addressed and
     * independent of the embedded tree body — the gate the embedded-blocks drop
     * relies on — and is equivalent to byte-equality because every save
     * re-stamps the reference from the same blocks. For a page not yet
     * ref-stamped (or a cleared reference) it falls back to the original P4b
     * byte-equality check against the embedded tree body.
     *
     * On an empty/missing shadow, any divergence, or any error, the tree body
     * (the source of truth while embedded blocks remain) is served unchanged —
     * output is byte-identical and the public site can never regress (never a
     * 503). Self-guards on profileId + both flags.
     *
     * P3c (drop): when `es_profile_tree_refs_only` is on AND the tree node's
     * embedded blocks are empty (a stripped/ref-only node, produced by the
     * `--drop-embedded` backfill), the embedded-body equality gate is skipped and
     * the shadow body is served authoritatively — there is no embedded body left to
     * gate against. It is still gated on the EXACT current locale having a stored
     * snapshot (never assemble's any-locale fallback) and, when a reference pins
     * this locale, on the stored snapshot still matching the pinned checksum; on
     * either miss it falls back to the (empty) tree. A still-embedded page is
     * untouched.
     */
    private function maybeServeEsProfileBody(PhotonWorkspace $workspace, string $key, PhotonDocumentData $treeDocument): PhotonDocumentData
    {
        if ($workspace->profileId === null
            || ! (bool) config('photon.es_profile_body', false)
            || ! (bool) config('photon.es_profile_pages', false)) {
            return $treeDocument;
        }

        try {
            $locale = $this->currentLocale();

            // A1/P4-profile Slice 4 — per-branch serve. When this request's branch
            // has a PUBLISHED ES surface (a branch publish landed a published body),
            // prefer THAT branch's body so a branch publish changes what this branch
            // serves, without affecting the default workspace or other branches.
            // Behind its own flag (a DIVERGENT switch, unlike the byte-equal gate
            // below) and returns null to fall through when there is no published
            // branch body for this locale.
            $branchServed = $this->maybeServeBranchPublishedBody($workspace, $key, $treeDocument, $locale);

            if ($branchServed instanceof PhotonDocumentData) {
                return $branchServed;
            }

            // The reference lookup is best-effort: if the snapshot cannot be read
            // it falls through to the embedded-body (P4b) gate rather than
            // aborting the serve.
            $reference = [];

            try {
                $resolved = $this->versioningBridge->getValue($workspace, 'page-ref:'.$key);
                $reference = is_array($resolved) ? $resolved : [];
            } catch (\Throwable) {
                $reference = [];
            }

            // Resolve the shadow by the STORED reference id when the tree node
            // carries one (the durable pointer that will replace the embedded
            // body); fall back to deriving it for pages not yet ref-stamped.
            $documentId = is_string($reference['documentId'] ?? null) && trim($reference['documentId']) !== ''
                ? $reference['documentId']
                : ProfileShadowDocument::documentId($workspace->profileId, $key);

            $view = DocumentView::query()->find($documentId);

            if ($view === null) {
                return $treeDocument;
            }

            $esBlocks = $this->staticPages->assemble($view, $locale)->toArray()['blocks'] ?? [];

            if (! is_array($esBlocks) || $esBlocks === []) {
                return $treeDocument;
            }

            $treeBlocks = $treeDocument->toArray()['blocks'] ?? [];
            $treeBlocksEmpty = ! is_array($treeBlocks) || $treeBlocks === [];

            // The stored snapshot for the EXACT current locale. assemble() above may
            // fall back to another locale's snapshot when this locale is missing;
            // the gate must never trust that fallback. The reference checksum (when
            // the node carries one pinning THIS locale) re-validates that the stored
            // body is still the content the reference pinned.
            $bodyView = DocumentBodyView::query()->find($view->body_aggregate_id);
            $snapshots = is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [];
            $localeSnapshotPresent = is_array($snapshots[$locale] ?? null);
            $storedChecksum = is_string($snapshots[$locale]['checksum'] ?? null) ? $snapshots[$locale]['checksum'] : null;
            $referenceChecksum = is_string($reference['checksum'] ?? null)
                && trim($reference['checksum']) !== ''
                && ($reference['locale'] ?? null) === $locale
                    ? $reference['checksum']
                    : null;

            // P3c (drop) — a stripped/ref-only node carries no embedded body, so
            // there is no embedded tree body left to gate the serve against: the
            // shadow body IS the page. Serve it so a dropped page renders instead of
            // going blank — but ONLY for the exact current locale (never assemble's
            // any-locale fallback) and, when a reference pins this locale, only when
            // the stored snapshot still matches the pinned checksum. Flag-gated and
            // scoped to empty-tree nodes; a still-embedded page keeps the guarded
            // byte-/checksum-equality transition untouched.
            $dropMode = $treeBlocksEmpty
                && (bool) config('photon.es_profile_tree_refs_only', false);

            if ($dropMode) {
                if (! $localeSnapshotPresent) {
                    return $treeDocument;
                }

                if ($referenceChecksum !== null && $referenceChecksum !== $storedChecksum) {
                    return $treeDocument;
                }
            } elseif ($referenceChecksum !== null) {
                // The tree node carries a reference pinning THIS locale: the ES body
                // is served only when its stored snapshot is byte-for-byte the
                // content the reference pinned (content-addressed, independent of the
                // embedded tree body).
                if ($referenceChecksum !== $storedChecksum) {
                    return $treeDocument;
                }
            } elseif (! is_array($treeBlocks) || ! $this->blocksEqual($esBlocks, $treeBlocks)) {
                // No usable reference (not yet ref-stamped, or cleared): keep the P4b
                // byte-equality check against the embedded tree body. Any mismatch /
                // empty / error falls back to the tree — never a 503, output identical.
                return $treeDocument;
            }

            return PhotonDocumentData::createFromPayload([
                ...$treeDocument->toArray(),
                'blocks' => $esBlocks,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return $treeDocument;
        }
    }

    /**
     * Serve a profile-branch page's PUBLISHED branch body (A1/P4-profile Slice 4).
     *
     * For a request on a branch whose per-branch row carries a published body
     * descriptor (a branch publish promoted it), materialize THAT body — a
     * per-branch DocumentBody resolved by aggregate id, NEVER via the shadow's
     * shared body_ref — and serve it in place of the tree body. So a branch publish
     * changes what this branch serves while the default workspace and every other
     * branch are untouched (each branch reads its own row by scope). Returns the
     * tree document with branch blocks swapped in, or null to fall through to the
     * shadow/tree serve when: the flag is off, no profile/branch context, no
     * published branch body, or the body has no non-empty snapshot for the exact
     * current locale (never serve blank, never another locale). Best-effort — any
     * failure falls through rather than aborting the serve.
     */
    private function maybeServeBranchPublishedBody(
        PhotonWorkspace $workspace,
        string $key,
        PhotonDocumentData $treeDocument,
        string $locale,
    ): ?PhotonDocumentData {
        if (! (bool) config('photon.es_profile_branch_serve', false)) {
            return null;
        }

        $profileId = $workspace->profileId;

        if ($profileId === null) {
            return null;
        }

        try {
            $documentId = ProfileShadowDocument::documentId($profileId, $key);
            $scopeId = DocumentBranchDraftStore::scopeId($profileId, $workspace->branch);
            $descriptor = $this->branchDrafts->find($documentId, $scopeId)?->published_body_descriptor;
            $bodyAggregateId = is_array($descriptor) && is_string($descriptor['body_aggregate_id'] ?? null)
                ? trim($descriptor['body_aggregate_id'])
                : '';

            if ($bodyAggregateId === '') {
                return null;
            }

            $esBlocks = $this->staticPages->blocksForBodyAggregate($bodyAggregateId, $locale);

            if ($esBlocks === []) {
                return null;
            }

            return PhotonDocumentData::createFromPayload([
                ...$treeDocument->toArray(),
                'blocks' => $esBlocks,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Deep equality that preserves block (list) ORDER but ignores associative-key
     * ordering, so a lossless encode/decode round-trip of the same blocks compares
     * equal regardless of map-key order.
     *
     * @param  array<int, mixed>  $a
     * @param  array<int, mixed>  $b
     */
    private function blocksEqual(array $a, array $b): bool
    {
        return $this->canonicalizeForCompare($a) === $this->canonicalizeForCompare($b);
    }

    private function canonicalizeForCompare(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $normalized = [];

        foreach ($value as $childKey => $child) {
            $normalized[$childKey] = $this->canonicalizeForCompare($child);
        }

        if (! $isList) {
            ksort($normalized);
        }

        return $normalized;
    }

    private function metadataHasChanged(
        array $currentPayload,
        PhotonDocumentData $submittedDocument,
    ): bool {
        return Arr::sortRecursive($currentPayload) !== Arr::sortRecursive(
            $this->metadataPayload($submittedDocument),
        );
    }

    private function currentLocale(): string
    {
        $locale = trim(strtolower((string) config('app.locale', 'en')));

        return $locale === '' ? 'en' : $locale;
    }
}
