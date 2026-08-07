<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

interface ProfileBranchProjectionReader
{
    public function exists(string $profileId, string $branchName): bool;

    public function headRevisionId(string $profileId, string $branchName): ?string;

    /**
     * @return array<string, mixed>|null
     */
    public function branch(string $profileId, string $branchName): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function branches(string $profileId): array;

    /**
     * @param  list<string>  $branchNames
     * @return array<string, array<string, mixed>>
     */
    public function branchesByNames(string $profileId, array $branchNames): array;

    /**
     * @param  list<string>  $profileIds
     * @return array<string, list<array<string, mixed>>>
     */
    public function branchesByProfileIds(array $profileIds): array;

    /**
     * @param  list<string>  $profileIds
     * @return array<string, string>
     */
    public function mainBranchPoliciesByProfileIds(array $profileIds): array;
}
