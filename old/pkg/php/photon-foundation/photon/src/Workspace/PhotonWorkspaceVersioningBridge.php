<?php

namespace Init\Photon\Workspace;

use Init\Photon\Support\PhotonLocalizedDocument;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceHeadMismatchException;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceReadonlyException;
use Init\Photon\Workspace\Exceptions\PhotonWorkspaceVersioningUnavailableException;

class PhotonWorkspaceVersioningBridge
{
    protected const PROFILE_MANAGER_CLASS = 'Init\\Photon\\Profiles\\Services\\WebsiteProfileManager';

    protected const PROFILE_WORKSPACE_CLASS = 'Init\\Photon\\Profiles\\Data\\WebsiteProfileWorkspace';

    /**
     * @var array<string, array<string, mixed>>
     */
    protected array $resolved = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    protected array $pendingSnapshots = [];

    public function __construct(
        protected PhotonLocalizedDocument $localizedDocument,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function describe(PhotonWorkspace $workspace): array
    {
        if (! $this->usesProfileVersioning($workspace)) {
            return [
                'workspace' => $workspace->toArray(),
                'capabilities' => $workspace->capabilities(),
                'profile' => null,
                'branch' => null,
                'revision' => null,
                'snapshot' => [],
            ];
        }

        return $this->resolve($workspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(PhotonWorkspace $workspace): array
    {
        if (! $this->usesProfileVersioning($workspace)) {
            return [];
        }

        $scopeKey = $workspace->scopeKey();

        if (array_key_exists($scopeKey, $this->pendingSnapshots)) {
            return $this->pendingSnapshots[$scopeKey];
        }

        /** @var array<string, mixed> $snapshot */
        $snapshot = $this->resolve($workspace)['snapshot'] ?? [];

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putValue(PhotonWorkspace $workspace, string $key, array $payload): void
    {
        if (! $this->usesProfileVersioning($workspace)) {
            return;
        }

        $snapshot = $this->mutableSnapshot($workspace);
        $segments = $this->keyToSegments($snapshot, $key);

        if ($segments === []) {
            return;
        }

        $this->setNestedValue($snapshot, $segments, $payload);
        $this->pendingSnapshots[$workspace->scopeKey()] = $snapshot;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getValue(PhotonWorkspace $workspace, string $key): ?array
    {
        if (! $this->usesProfileVersioning($workspace)) {
            return null;
        }

        if (preg_match('/^document:(.+)$/', $key, $matches) === 1) {
            $documentKey = $matches[1];
            $snapshot = $this->snapshot($workspace);

            if (str_starts_with($documentKey, 'site:')) {
                $regionKey = substr($documentKey, 5);
                $document = $this->resolveSnapshotDocument(
                    $snapshot['site']['regions'][$regionKey]['document'] ?? null,
                );

                return is_array($document) ? $document : null;
            }

            $document = $this->resolveSnapshotDocument(
                $snapshot['pages'][$documentKey]['document'] ?? null,
            );

            return is_array($document) ? $document : null;
        }

        $segments = $this->keyToSegments($this->snapshot($workspace), $key);

        if ($segments === []) {
            return null;
        }

        $value = $this->getNestedValue($this->snapshot($workspace), $segments);

        return is_array($value) ? $value : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allForPrefix(PhotonWorkspace $workspace, string $prefix): array
    {
        if (! $this->usesProfileVersioning($workspace)) {
            return [];
        }

        if ($prefix !== 'document:') {
            return [];
        }

        $items = [];
        $snapshot = $this->snapshot($workspace);

        foreach ((array) ($snapshot['pages'] ?? []) as $pageKey => $page) {
            if (! is_string($pageKey) || ! is_array($page)) {
                continue;
            }

            $document = $this->resolveSnapshotDocument($page['document'] ?? null);

            if (is_array($document)) {
                $items['document:'.$pageKey] = $document;
            }
        }

        foreach ((array) (($snapshot['site'] ?? [])['regions'] ?? []) as $regionKey => $region) {
            if (! is_string($regionKey) || ! is_array($region)) {
                continue;
            }

            $document = $this->resolveSnapshotDocument(($region['document'] ?? null));

            if (is_array($document)) {
                $items['document:site:'.$regionKey] = $document;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $changeSummary
     * @return array<string, mixed>|null
     */
    public function commitPendingSnapshot(
        PhotonWorkspace $workspace,
        ?string $expectedHeadRevisionId,
        array $actor = [],
        string $message = 'Photon update',
        array $changeSummary = [],
    ): ?array {
        if (! $this->usesProfileVersioning($workspace)) {
            return null;
        }

        $resolved = $this->resolve($workspace);
        $capabilities = is_array($resolved['capabilities'] ?? null) ? $resolved['capabilities'] : [];
        $currentHeadRevisionId = is_string($resolved['revision']['id'] ?? null)
            ? $resolved['revision']['id']
            : null;

        if (($resolved['workspace']['readonly'] ?? false) === true || ($capabilities['isReadonlyRevision'] ?? false) === true) {
            throw new PhotonWorkspaceReadonlyException('Historical revisions are readonly.');
        }

        if (($capabilities['canCommit'] ?? false) !== true) {
            throw new PhotonWorkspaceReadonlyException('Photon workspace is not writable.');
        }

        if ($expectedHeadRevisionId === null || $expectedHeadRevisionId !== $currentHeadRevisionId) {
            throw new PhotonWorkspaceHeadMismatchException($expectedHeadRevisionId, $currentHeadRevisionId);
        }

        $snapshot = $this->mutableSnapshot($workspace);
        $manager = app($this->profileManagerClass());
        $profileWorkspaceClass = $this->profileWorkspaceClass();
        $profileWorkspace = new $profileWorkspaceClass(
            $workspace->profileId,
            $workspace->branch,
            null,
            false,
        );

        /** @var array<string, mixed> $result */
        $result = $manager->commitWorkspace(
            $profileWorkspace,
            $snapshot,
            $actor,
            $message,
            $changeSummary,
            $currentHeadRevisionId,
        );

        unset($this->pendingSnapshots[$workspace->scopeKey()]);
        unset($this->resolved[$workspace->scopeKey()]);

        return $result;
    }

    public function forget(PhotonWorkspace $workspace): void
    {
        unset($this->pendingSnapshots[$workspace->scopeKey()]);
        unset($this->resolved[$workspace->scopeKey()]);
    }

    public function usesProfileVersioning(PhotonWorkspace $workspace): bool
    {
        return $workspace->profileId !== null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolve(PhotonWorkspace $workspace): array
    {
        $scopeKey = $workspace->scopeKey();

        if (array_key_exists($scopeKey, $this->resolved)) {
            return $this->resolved[$scopeKey];
        }

        $managerClass = $this->profileManagerClass();
        $workspaceClass = $this->profileWorkspaceClass();
        $manager = app($managerClass);
        $profileWorkspace = new $workspaceClass(
            $workspace->profileId,
            $workspace->branch,
            $workspace->revisionId,
            $workspace->readonly,
        );

        /** @var array<string, mixed> $resolved */
        $resolved = $manager->resolveWorkspace($profileWorkspace);

        return $this->resolved[$scopeKey] = $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    protected function mutableSnapshot(PhotonWorkspace $workspace): array
    {
        $scopeKey = $workspace->scopeKey();

        if (! array_key_exists($scopeKey, $this->pendingSnapshots)) {
            $this->pendingSnapshots[$scopeKey] = $this->snapshot($workspace);
        }

        return $this->pendingSnapshots[$scopeKey];
    }

    /**
     * @return list<string>
     */
    protected function keyToSegments(array $snapshot, string $key): array
    {
        if (preg_match('/^document:(.+)$/', $key, $matches) === 1) {
            $documentKey = $matches[1];

            if (str_starts_with($documentKey, 'site:')) {
                return ['site', 'regions', substr($documentKey, 5), 'document'];
            }

            return ['pages', $documentKey, 'document'];
        }

        // A1/P3c — the page body REFERENCE lives as a sibling of the embedded
        // 'document' under the same page node, so it survives tree normalization
        // (which preserves arbitrary page-node keys) and stays inert to the
        // existing document read path (allForPrefix only reads ['document']).
        if (preg_match('/^page-ref:(.+)$/', $key, $matches) === 1) {
            $pageKey = $matches[1];

            if (str_starts_with($pageKey, 'site:')) {
                return [];
            }

            return ['pages', $pageKey, 'bodyRef'];
        }

        if (preg_match('/^site-setting:(.+)$/', $key, $matches) === 1) {
            return ['site', 'settings', $matches[1]];
        }

        if (preg_match('/^resource:publication:([^:]+):(.+)$/', $key, $matches) === 1) {
            return ['pages', 'publication:'.$matches[1].':single', 'resources', 'publication:'.$matches[2]];
        }

        if (preg_match('/^page-settings:publication-seo:(template|record):([^:]+):?(.*)$/', $key, $matches) === 1) {
            $scope = $matches[1];
            $entityCode = $matches[2];
            $slug = $matches[3] !== '' ? $matches[3] : '__template__';

            return ['pages', 'publication:'.$entityCode.':single', 'seo', $scope, $slug];
        }

        if (preg_match('/^page-settings:seo:(page|template):([^:]+)$/', $key, $matches) === 1) {
            $scope = $matches[1];
            $pageHash = $matches[2];
            $pageKey = $this->resolveSnapshotPageKeyByHash($snapshot, $pageHash);

            if ($pageKey !== null) {
                return ['pages', $pageKey, 'seo', $scope];
            }
        }

        return [];
    }

    protected function resolveSnapshotPageKeyByHash(array $snapshot, string $pageHash): ?string
    {
        foreach ((array) ($snapshot['pages'] ?? []) as $pageKey => $page) {
            if (! is_string($pageKey) || ! is_array($page)) {
                continue;
            }

            if ($this->snapshotPageHash($pageKey, $page) === $pageHash) {
                return $pageKey;
            }
        }

        return null;
    }

    protected function snapshotPageHash(string $pageKey, array $page): ?string
    {
        $document = $this->resolveSnapshotDocument($page['document'] ?? null);

        if (! is_array($document)) {
            return null;
        }

        $route = (string) ($document['route'] ?? '');
        $routePattern = (string) ($document['routePattern'] ?? $route);

        if ($route === '' || $routePattern === '') {
            return null;
        }

        return md5($pageKey.'|'.$routePattern.'|'.$route);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveSnapshotDocument(mixed $document): ?array
    {
        if (! is_array($document)) {
            return null;
        }

        return $this->localizedDocument->canonicalizeDocument(
            $document,
            (string) config('app.fallback_locale', config('app.locale', 'en')),
        );
    }

    protected function getNestedValue(array $payload, array $segments): mixed
    {
        $current = $payload;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return null;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $segments
     * @param  array<string, mixed>  $value
     */
    protected function setNestedValue(array &$payload, array $segments, array $value): void
    {
        $cursor = &$payload;
        $lastIndex = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            if ($index === $lastIndex) {
                $cursor[$segment] = $value;

                return;
            }

            if (! is_array($cursor[$segment] ?? null)) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }
    }

    protected function profileManagerClass(): string
    {
        if (! class_exists(self::PROFILE_MANAGER_CLASS) || ! app()->bound(self::PROFILE_MANAGER_CLASS)) {
            throw new PhotonWorkspaceVersioningUnavailableException(
                'Photon profile versioning is unavailable in the current container.',
            );
        }

        return self::PROFILE_MANAGER_CLASS;
    }

    protected function profileWorkspaceClass(): string
    {
        if (! class_exists(self::PROFILE_WORKSPACE_CLASS)) {
            throw new PhotonWorkspaceVersioningUnavailableException(
                'Photon profile workspace DTO is unavailable in the current container.',
            );
        }

        return self::PROFILE_WORKSPACE_CLASS;
    }
}
