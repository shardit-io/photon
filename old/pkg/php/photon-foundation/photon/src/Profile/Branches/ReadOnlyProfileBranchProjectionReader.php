<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

/**
 * Read-side branch projection dependency that keeps the raw store behind a
 * read-only surface when injected into legacy/current-state readers.
 */
final class ReadOnlyProfileBranchProjectionReader implements ProfileBranchProjectionReader
{
    public function __construct(
        private readonly DbProfileBranchProjectionStore $store,
    ) {}

    public function exists(string $profileId, string $branchName): bool
    {
        return $this->store->exists($profileId, $branchName);
    }

    public function headRevisionId(string $profileId, string $branchName): ?string
    {
        return $this->store->headRevisionId($profileId, $branchName);
    }

    public function branch(string $profileId, string $branchName): ?array
    {
        return $this->store->branch($profileId, $branchName);
    }

    public function branches(string $profileId): array
    {
        return $this->store->branches($profileId);
    }

    public function branchesByNames(string $profileId, array $branchNames): array
    {
        return $this->store->branchesByNames($profileId, $branchNames);
    }

    public function branchesByProfileIds(array $profileIds): array
    {
        return $this->store->branchesByProfileIds($profileIds);
    }

    public function mainBranchPoliciesByProfileIds(array $profileIds): array
    {
        return $this->store->mainBranchPoliciesByProfileIds($profileIds);
    }
}
