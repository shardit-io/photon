<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class CleanupStagedUploadsActivity extends PhotonActivity
{
    public function __construct(
        private readonly StagedFileMutationCoordinator $coordinator,
    ) {}

    /**
     * Reacts to failed entity creation by purging its staged uploads in batch.
     *
     * This implementation avoids N+1 synchronous storage RPC calls by using
     * the coordinator's batch cleanup logic.
     */
    public function cleanupForEntityCreationFailure(EntityCreationFailed $event): void
    {
        AssertNoSideEffectsDuringReplay::assert('Staged upload cleanup must not run during replay.');

        $this->coordinator->cleanupForEntityCreationFailure($event);
    }
}
