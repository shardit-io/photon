<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing\Fixtures;

use Init\Photon\VersionedState\Temporal\PhotonWorkflow;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

/**
 * Workflow whose body invokes {@see AssertNoSideEffectsDuringReplay::assert()}.
 * Under a normal run the assertion is a no-op; re-running the entrypoint
 * inside ReplayContext::replaying() must surface the
 * SideEffectDuringReplayException — proving the assertion observes the same
 * singleton flag the rest of the framework reads.
 */
final class ReplaySensitiveWorkflow extends PhotonWorkflow
{
    public function run(): string
    {
        AssertNoSideEffectsDuringReplay::assert('replay-sensitive workflow body');

        return 'live';
    }
}
