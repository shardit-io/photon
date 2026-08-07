<?php

namespace Init\Photon\Search\Services;

use Init\Photon\Data\PhotonAreaData;
use Init\Photon\Data\PhotonBlockData;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Contracts\PhotonPageDefinition;
use Init\Photon\Pages\Contracts\PhotonSearchablePageDefinition;
use Init\Photon\Pages\Registry\PhotonPageRegistry;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceVersioningBridge;

class PhotonSearchService
{
    public function __construct(
        protected PhotonDocumentStore $documentStore,
        protected PhotonPageRegistry $pageRegistry,
        protected EventSourcedStaticPageRepository $staticPages,
        protected PhotonSearchTextExtractor $textExtractor,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceVersioningBridge $versioningBridge,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $limit = 20, ?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();

        return $this->workspaceContext->run($workspace, function () use ($query, $limit, $workspace): array {
            $normalizedQuery = trim($query);
            $normalizedLimit = max(1, min($limit, 50));

            if ($normalizedQuery === '' || mb_strlen($normalizedQuery) < 2) {
                return [];
            }

            $results = [];

            foreach ($this->staticDocuments($workspace) as $key => $document) {
                $results = [
                    ...$results,
                    ...$this->searchDocument(
                        pageKey: $key,
                        pageName: $document->name,
                        pageGroup: 'Pages',
                        pageKind: 'page',
                        route: $document->route,
                        document: $document,
                        resources: [],
                        query: $normalizedQuery,
                    ),
                ];
            }

            foreach ($this->pageRegistry->all() as $pageDefinition) {
                if (! $pageDefinition instanceof PhotonSearchablePageDefinition) {
                    continue;
                }

                $storedDocument = $this->documentStore->find($pageDefinition->key(), workspace: $workspace) ?? $pageDefinition->fallbackDocument();

                foreach ($pageDefinition->searchCandidates($normalizedQuery, $normalizedLimit) as $candidate) {
                    $resolvedDocument = $pageDefinition->resolveDocument($storedDocument, $candidate->context);
                    $resources = $pageDefinition->resolveResources($candidate->context);

                    $results = [
                        ...$results,
                        ...$this->searchDocument(
                            pageKey: $pageDefinition->key(),
                            pageName: $candidate->name,
                            pageGroup: $pageDefinition->group(),
                            pageKind: $pageDefinition->kind(),
                            route: $candidate->route,
                            document: $resolvedDocument,
                            resources: $resources,
                            query: $normalizedQuery,
                        ),
                    ];
                }
            }

            usort(
                $results,
                static fn (array $left, array $right): int => [$right['score'], $left['pageName'], $left['route'], $left['occurrence']]
                    <=> [$left['score'], $right['pageName'], $right['route'], $right['occurrence']],
            );

            return array_values(array_slice($results, 0, $normalizedLimit));
        });
    }

    /**
     * @param array<string, mixed> $resources
     * @return array<int, array<string, mixed>>
     */
    protected function searchDocument(
        string $pageKey,
        string $pageName,
        ?string $pageGroup,
        string $pageKind,
        string $route,
        PhotonDocumentData $document,
        array $resources,
        string $query,
    ): array {
        $results = [];

        foreach ($document->blocks as $block) {
            $results = [...$results, ...$this->searchBlock(
                pageKey: $pageKey,
                pageName: $pageName,
                pageGroup: $pageGroup,
                pageKind: $pageKind,
                route: $route,
                block: $block,
                resources: $resources,
                query: $query,
            )];
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $resources
     * @return array<int, array<string, mixed>>
     */
    protected function searchBlock(
        string $pageKey,
        string $pageName,
        ?string $pageGroup,
        string $pageKind,
        string $route,
        PhotonBlockData $block,
        array $resources,
        string $query,
    ): array {
        $results = [];
        $bindingPaths = array_keys($block->bindings);

        $fieldTexts = $this->collectPropTexts($block->props, '', $bindingPaths);

        foreach ($block->bindings as $path => $binding) {
            if (! is_array($binding)) {
                continue;
            }

            $source = $binding['source'] ?? null;
            $bindingPath = $binding['path'] ?? null;

            if (! is_string($source) || ! is_string($bindingPath) || ! array_key_exists($source, $resources)) {
                continue;
            }

            $resolvedValue = $this->getValueAtPath($resources[$source], $bindingPath);
            $resolvedText = $this->textExtractor->extract($resolvedValue);

            if ($resolvedText === null || ! $this->isSearchablePath($path)) {
                continue;
            }

            $fieldTexts[$path] = $resolvedText;
        }

        foreach ($fieldTexts as $path => $text) {
            $results = [
                ...$results,
                ...$this->matchText(
                    pageKey: $pageKey,
                    pageName: $pageName,
                    pageGroup: $pageGroup,
                    pageKind: $pageKind,
                    route: $route,
                    blockId: $block->id,
                    path: $path,
                    text: $text,
                    query: $query,
                ),
            ];
        }

        foreach ($block->areas as $area) {
            $results = [...$results, ...$this->searchArea(
                pageKey: $pageKey,
                pageName: $pageName,
                pageGroup: $pageGroup,
                pageKind: $pageKind,
                route: $route,
                area: $area,
                resources: $resources,
                query: $query,
            )];
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $resources
     * @return array<int, array<string, mixed>>
     */
    protected function searchArea(
        string $pageKey,
        string $pageName,
        ?string $pageGroup,
        string $pageKind,
        string $route,
        PhotonAreaData $area,
        array $resources,
        string $query,
    ): array {
        $results = [];

        foreach ($area->blocks as $block) {
            $results = [...$results, ...$this->searchBlock(
                pageKey: $pageKey,
                pageName: $pageName,
                pageGroup: $pageGroup,
                pageKind: $pageKind,
                route: $route,
                block: $block,
                resources: $resources,
                query: $query,
            )];
        }

        return $results;
    }

    /**
     * @return array<string, PhotonDocumentData>
     */
    protected function staticDocuments(PhotonWorkspace $workspace): array
    {
        $legacyDocuments = $this->documentStore->all(workspace: $workspace);

        if (! $this->versioningBridge->usesProfileVersioning($workspace) && $workspace->isDefault()) {
            $eventSourced = $this->staticPages->all();
            $shadowedRoutes = [];

            foreach ($eventSourced as $document) {
                $shadowedRoutes[$document->route] = true;
            }

            foreach ($legacyDocuments as $key => $document) {
                if (! isset($eventSourced[$key]) && ! isset($shadowedRoutes[$document->route])) {
                    $eventSourced[$key] = $document;
                }
            }

            $legacyDocuments = $eventSourced;
        }

        $dynamicKeys = array_map(
            static fn (PhotonPageDefinition $page): string => $page->key(),
            $this->pageRegistry->all(),
        );

        return array_filter(
            $legacyDocuments,
            static fn (PhotonDocumentData $document, string $key): bool => ! in_array($key, $dynamicKeys, true)
                && ! str_starts_with($key, 'site:'),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param array<int, string> $bindingPaths
     * @return array<string, string>
     */
    protected function collectPropTexts(mixed $value, string $path, array $bindingPaths): array
    {
        if ($path !== '' && in_array($path, $bindingPaths, true)) {
            return [];
        }

        $text = $this->textExtractor->extract($value);

        if ($text !== null) {
            return $path !== '' && $this->isSearchablePath($path)
                ? [$path => $text]
                : [];
        }

        if (! is_array($value)) {
            return [];
        }

        $collected = [];

        foreach ($value as $key => $child) {
            $childPath = $path === ''
                ? (string) $key
                : $path . '.' . $key;

            $collected = [
                ...$collected,
                ...$this->collectPropTexts($child, $childPath, $bindingPaths),
            ];
        }

        return $collected;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function matchText(
        string $pageKey,
        string $pageName,
        ?string $pageGroup,
        string $pageKind,
        string $route,
        string $blockId,
        string $path,
        string $text,
        string $query,
    ): array {
        $results = [];
        $haystack = mb_strtolower($text);
        $needle = mb_strtolower($query);
        $searchOffset = 0;
        $occurrence = 0;

        while (($matchOffset = mb_strpos($haystack, $needle, $searchOffset)) !== false) {
            $snippet = $this->textExtractor->buildSnippet(
                $text,
                $matchOffset,
                mb_strlen($query),
            );
            $targetId = $this->buildTargetId($blockId, $path);
            $score = $this->scoreMatch($path, $text, $query, $matchOffset);

            $results[] = [
                'id' => sha1(implode('|', [$route, $targetId, (string) $occurrence, $snippet])),
                'pageKey' => $pageKey,
                'pageName' => $pageName,
                'pageGroup' => $pageGroup,
                'pageKind' => $pageKind,
                'route' => $route,
                'blockId' => $blockId,
                'path' => $path,
                'targetId' => $targetId,
                'occurrence' => $occurrence,
                'snippet' => $snippet,
                'score' => $score,
            ];

            $occurrence++;
            $searchOffset = $matchOffset + max(1, mb_strlen($needle));
        }

        return $results;
    }

    protected function getValueAtPath(mixed $value, string $path): mixed
    {
        if ($path === '') {
            return $value;
        }

        $current = $value;

        foreach (explode('.', $path) as $segment) {
            if (! is_array($current)) {
                return null;
            }

            if (array_key_exists($segment, $current)) {
                $current = $current[$segment];
                continue;
            }

            if (ctype_digit($segment) && array_key_exists((int) $segment, $current)) {
                $current = $current[(int) $segment];
                continue;
            }

            return null;
        }

        return $current;
    }

    protected function buildTargetId(string $blockId, string $path): string
    {
        return sprintf('%s::%s', $blockId, $path);
    }

    protected function isSearchablePath(string $path): bool
    {
        $segments = explode('.', $path);
        $last = strtolower((string) end($segments));

        if (in_array($last, [
            'href',
            'url',
            'id',
            'slug',
            'route',
            'path',
            'key',
            'fileName',
            'filename',
            'mimeType',
            'mimetype',
            'extension',
            'mediaId',
            'temporaryUploadId',
            'uploadedAt',
            'expiresAt',
            'kind',
        ], true)) {
            return false;
        }

        return true;
    }

    protected function scoreMatch(string $path, string $text, string $query, int $offset): int
    {
        $segments = explode('.', $path);
        $last = strtolower((string) end($segments));
        $textLower = mb_strtolower($text);
        $queryLower = mb_strtolower($query);
        $score = 1000 - min($offset, 400);

        if (in_array($last, ['title', 'name', 'label'], true)) {
            $score += 260;
        } elseif (in_array($last, ['excerpt', 'summary', 'description', 'body'], true)) {
            $score += 180;
        } elseif (in_array($last, ['content'], true)) {
            $score += 120;
        }

        if ($textLower === $queryLower) {
            $score += 180;
        } elseif (str_starts_with($textLower, $queryLower)) {
            $score += 90;
        }

        return $score;
    }
}
