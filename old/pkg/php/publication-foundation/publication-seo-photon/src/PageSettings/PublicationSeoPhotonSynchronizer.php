<?php

namespace Init\PublicationSeoPhoton\PageSettings;

use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\PublicationPhoton\Pages\PublicationSinglePageDefinition;
use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoMetaResourceTemplate;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;
use Init\Seo\Services\SeoMetaService;
use Init\SeoPhoton\Support\SeoPhotonSettingsPayloadFactory;
use Init\SeoPhoton\Support\SeoPhotonSettingsPersister;
use Init\Photon\Pages\Support\PhotonPageRuntime;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceStore;

class PublicationSeoPhotonSynchronizer
{
    public function __construct(
        protected SeoMetaService $seoMetaService,
        protected SeoMetaResourceTemplateResolver $resourceTemplateResolver,
        protected SeoPhotonSettingsPayloadFactory $payloadFactory,
        protected SeoPhotonSettingsPersister $persister,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceStore $workspaceStore,
    ) {
    }

    public function supportsScope(PhotonPageRuntime $page, string $scope): bool
    {
        if (! $page->definition instanceof PublicationSinglePageDefinition) {
            return false;
        }

        return match ($scope) {
            'template' => true,
            'record' => $page->route !== $page->routePattern,
            default => false,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolve(PhotonPageRuntime $page, string $scope): ?array
    {
        if (! $this->supportsScope($page, $scope)) {
            return null;
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            $workspaceValue = $this->workspaceStore->get($workspace, $this->workspaceKey($page, $scope));

            if (is_array($workspaceValue)) {
                return $workspaceValue;
            }
        }

        return $this->resolveCanonicalPayload($page, $scope);
    }

    public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void
    {
        if (! $this->supportsScope($page, $scope) || ! is_array($value)) {
            return;
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            $this->workspaceStore->put($workspace, $this->workspaceKey($page, $scope), $value);

            return;
        }

        if ($scope === 'template') {
            $entityCode = $this->entityCode($page);
            $entityLabel = PublicationEntityRegistry::label($entityCode);
            $template = $this->resourceTemplateResolver->findDefaultForResource(
                Publication::class,
                ['entity_code' => $entityCode],
            );

            $template ??= new SeoMetaResourceTemplate([
                'resource_type' => Publication::class,
                'scope_key' => 'entity_code',
                'scope_value' => $entityCode,
                'code' => 'publication_' . $entityCode,
                'name' => 'SEO template: ' . $entityLabel,
                'is_default' => true,
            ]);

            $template->forceFill([
                'resource_type' => Publication::class,
                'scope_key' => 'entity_code',
                'scope_value' => $entityCode,
                'code' => $template->code ?: 'publication_' . $entityCode,
                'name' => $template->name ?: 'SEO template: ' . $entityLabel,
                'is_default' => true,
            ]);

            $this->persister->syncResourceTemplate($template, $value);

            return;
        }

        $publication = $this->publicationFromPage($page);
        /** @var SeoMeta $seoMeta */
        $seoMeta = $publication->seoMeta()->firstOrNew();
        $seoMeta->seoable()->associate($publication);
        $this->persister->syncSeoMeta($seoMeta, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveRuntimeData(PhotonPageRuntime $page): array
    {
        if (! $page->definition instanceof PublicationSinglePageDefinition) {
            return [];
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            $recordSeo = $this->resolve($page, 'record');

            if (is_array($recordSeo)) {
                return [
                    'seo' => $recordSeo,
                ];
            }

            $templateSeo = $this->resolve($page, 'template');

            return is_array($templateSeo)
                ? ['seo' => $templateSeo]
                : [];
        }

        $publication = $this->publicationFromPage($page);
        $publication->loadMissing(['seoMeta.resourceTemplate.globalTemplate', 'seoMeta.media']);
        $seoData = $this->seoMetaService->getEntitySeoData($publication);

        if ($seoData === null) {
            return [];
        }

        return [
            'seo' => $seoData->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveCanonicalPayload(PhotonPageRuntime $page, string $scope): array
    {
        $entityCode = $this->entityCode($page);

        if ($scope === 'template') {
            $template = $this->resourceTemplateResolver->findDefaultForResource(
                Publication::class,
                ['entity_code' => $entityCode],
            );

            return $this->payloadFactory->fromResourceTemplate(
                $template,
                [
                    'id' => $template?->getKey(),
                    'entityCode' => $entityCode,
                ],
            );
        }

        $publication = $this->publicationFromPage($page);
        $publication->loadMissing(['seoMeta.resourceTemplate.globalTemplate']);

        return $this->payloadFactory->fromSeoMeta(
            $publication->seoMeta,
            Publication::class,
            ['entity_code' => $entityCode],
            [
                'id' => $publication->seoMeta?->getKey(),
            ],
        );
    }

    protected function entityCode(PhotonPageRuntime $page): string
    {
        return (string) ($page->context['entityCode'] ?? '');
    }

    protected function publicationFromPage(PhotonPageRuntime $page): Publication
    {
        return Publication::query()
            ->publiclyVisible()
            ->where('entity_code', $this->entityCode($page))
            ->where('slug', (string) ($page->context['slug'] ?? ''))
            ->firstOrFail();
    }

    protected function workspaceKey(PhotonPageRuntime $page, string $scope): string
    {
        return implode(':', [
            'page-settings',
            'publication-seo',
            $scope,
            $this->entityCode($page),
            (string) ($page->context['slug'] ?? '__template__'),
        ]);
    }
}
