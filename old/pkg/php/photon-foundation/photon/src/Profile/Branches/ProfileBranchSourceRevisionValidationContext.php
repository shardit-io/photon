<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Branches;

use Closure;

/**
 * Process-scoped stack of source-revision validations performed by the
 * CreateBranch command handler. Handler-driven appends push the normalized
 * profile/branch/revision tuple before EventStore::append(); the projector can
 * trust only the active tuple and avoid repeating the same revision lookup.
 *
 * Direct EventStore::append() callers never enter this scope, so append-path
 * branch events still re-validate against ProfileRevisionView in the
 * projector.
 */
final class ProfileBranchSourceRevisionValidationContext
{
    /** @var list<array{profileId: string, branchName: string, sourceRevisionId: string}> */
    private array $stack = [];

    public function isValidated(string $profileId, string $branchName, string $sourceRevisionId): bool
    {
        if ($this->stack === []) {
            return false;
        }

        $current = $this->stack[array_key_last($this->stack)];

        return $current['profileId'] === $profileId
            && $current['branchName'] === $branchName
            && $current['sourceRevisionId'] === $sourceRevisionId;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function withValidatedSourceRevision(
        string $profileId,
        string $branchName,
        string $sourceRevisionId,
        Closure $work,
    ): mixed {
        $this->stack[] = [
            'profileId' => $profileId,
            'branchName' => $branchName,
            'sourceRevisionId' => $sourceRevisionId,
        ];

        try {
            return $work();
        } finally {
            array_pop($this->stack);
        }
    }
}
