<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

interface ImportedProfileBranchReader
{
    public function exists(string $profileId, string $branchName): bool;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function branchesByName(string $profileId): array;

    /**
     * @param  list<string>  $profileIds
     * @return array<string, string>
     */
    public function mainBranchPoliciesByProfileIds(array $profileIds): array;
}
