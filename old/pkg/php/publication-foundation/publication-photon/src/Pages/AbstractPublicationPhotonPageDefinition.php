<?php

namespace Init\PublicationPhoton\Pages;

use Illuminate\Support\Str;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Contracts\PhotonPageDefinition;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceStore;

abstract class AbstractPublicationPhotonPageDefinition implements PhotonPageDefinition
{
    public function __construct(
        protected string $entityCode,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceStore $workspaceStore,
    ) {
    }

    public function group(): ?string
    {
        return $this->copy('Publication', 'Публикации');
    }

    public function description(): ?string
    {
        return null;
    }

    public function resolveDocument(
        PhotonDocumentData $document,
        array $context,
    ): PhotonDocumentData {
        return PhotonDocumentData::createFromPayload([
            ...$document->toArray(),
            'name' => $this->name(),
            'route' => $this->routePattern(),
        ]);
    }

    public function prepareDocumentForSave(
        PhotonDocumentData $storedDocument,
        PhotonDocumentData $submittedDocument,
        array $context,
    ): PhotonDocumentData {
        return PhotonDocumentData::createFromPayload([
            ...$submittedDocument->toArray(),
            'name' => $this->name(),
            'route' => $this->routePattern(),
        ]);
    }

    public function toCatalogItem(): array
    {
        $navigationRoute = $this->navigationRoute();

        return [
            'key' => $this->key(),
            'name' => $this->name(),
            'description' => $this->description(),
            'group' => $this->group(),
            'kind' => $this->kind(),
            'route' => $navigationRoute ?? $this->routePattern(),
            'routePattern' => $this->routePattern(),
            'navigationRoute' => $navigationRoute,
            'canOpen' => $this->canOpen(),
            'canDuplicate' => $this->canDuplicate(),
        ];
    }

    public function canDuplicate(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveResources(array $context): array
    {
        return [];
    }

    public function persistResources(array $context, array $resources): void
    {
    }

    protected function entity(): array
    {
        return PublicationEntityRegistry::entity($this->entityCode);
    }

    protected function entityLabel(): string
    {
        return $this->entity()['label'];
    }

    protected function pluralLabel(): string
    {
        return $this->entity()['plural_label'];
    }

    protected function singularLabel(): string
    {
        return $this->entity()['singular_label'];
    }

    protected function copy(string $en, string $ru): string
    {
        return $this->locale() === 'ru' ? $ru : $en;
    }

    protected function locale(): string
    {
        return Str::of((string) app()->getLocale())
            ->trim()
            ->lower()
            ->replace('_', '-')
            ->before('-')
            ->value() ?: 'en';
    }

    protected function archiveRoute(): string
    {
        $configured = config("publication.entities.{$this->entityCode}.photon.archive_route");

        if (is_string($configured) && trim($configured) !== '') {
            return $this->normalizePath($configured);
        }

        return '/' . trim($this->entityCode, '/');
    }

    protected function singleRoute(): string
    {
        $configured = config("publication.entities.{$this->entityCode}.photon.single_route");

        if (is_string($configured) && trim($configured) !== '') {
            return $this->normalizePath($configured);
        }

        return $this->archiveRoute() . '/{slug}';
    }

    protected function normalizePath(string $path): string
    {
        $normalized = '/' . ltrim(trim($path), '/');

        return rtrim($normalized, '/') ?: '/';
    }

    /**
     * @return array<string, string>|null
     */
    protected function matchRoutePattern(string $pattern, string $path): ?array
    {
        $patternSegments = explode('/', trim($pattern, '/'));
        $pathSegments = explode('/', trim($path, '/'));

        if ($pattern === '/' && $path === '/') {
            return [];
        }

        if (count($patternSegments) !== count($pathSegments)) {
            return null;
        }

        $matches = [];

        foreach ($patternSegments as $index => $segment) {
            $candidate = $pathSegments[$index] ?? '';

            if (preg_match('/^\{([A-Za-z0-9_]+)\}$/', $segment, $groups) === 1) {
                $matches[$groups[1]] = $candidate;
                continue;
            }

            if ($segment !== $candidate) {
                return null;
            }
        }

        return $matches;
    }

    /**
     * @param array<string, string> $parameters
     */
    protected function buildRoute(string $pattern, array $parameters): string
    {
        $route = $pattern;

        foreach ($parameters as $key => $value) {
            $route = str_replace('{' . $key . '}', $value, $route);
        }

        return $route;
    }

    protected function latestPublishedPublication(): ?Publication
    {
        return Publication::query()
            ->publiclyVisible()
            ->where('entity_code', $this->entityCode)
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function workspaceValue(string $key): ?array
    {
        $workspace = $this->workspaceContext->current();

        return $this->workspaceStore->get($workspace, $key);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function putWorkspaceValue(string $key, array $payload): void
    {
        $workspace = $this->workspaceContext->current();
        $this->workspaceStore->put($workspace, $key, $payload);
    }

    protected function workspaceUsesOverrides(): bool
    {
        return ! $this->workspaceContext->current()->isDefault();
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    protected function makeDocument(
        string $suffix,
        array $blocks,
    ): PhotonDocumentData {
        return PhotonDocumentData::createFromPayload([
            'id' => Str::of('photon-' . $this->entityCode . '-' . $suffix)
                ->replaceMatches('/[^A-Za-z0-9\-]+/', '-')
                ->lower()
                ->value(),
            'name' => $this->name(),
            'route' => $this->routePattern(),
            'updatedAt' => now()->toISOString(),
            'blocks' => $blocks,
        ]);
    }
}
