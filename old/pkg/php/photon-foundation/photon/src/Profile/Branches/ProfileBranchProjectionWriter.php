<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

interface ProfileBranchProjectionWriter
{
    /**
     * @param  array<string, mixed>  $actor
     */
    public function upsertBranch(
        string $profileId,
        string $name,
        string $headRevisionId,
        string $createdFromRevisionId,
        bool $isMain,
        bool $isLocked,
        array $actor,
        string $ts,
        string $directWritePolicy = 'allowed',
    ): void;

    /**
     * Insert a non-main branch only when the profile already has a projected
     * main branch row and no projected row already exists for the normalized
     * target branch name on a supported atomic-upsert driver.
     *
     * Returns true when the branch row was inserted and false when the
     * normalized target branch name is reserved, contains unsupported
     * characters, the profile has no projected main branch yet, or a projected
     * row already exists for that branch name. Unsupported drivers must fail
     * closed rather than degrade to a read-before-write sequence.
     *
     * @param  array<string, mixed>  $actor
     */
    public function upsertNonMainBranch(
        string $profileId,
        string $name,
        string $headRevisionId,
        string $createdFromRevisionId,
        array $actor,
        string $ts,
    ): bool;

    public function updateHeadRevisionId(string $profileId, string $branchName, string $headRevisionId, string $ts): void;

    public function updateMainBranchLock(string $profileId, bool $locked, string $ts): void;
}
