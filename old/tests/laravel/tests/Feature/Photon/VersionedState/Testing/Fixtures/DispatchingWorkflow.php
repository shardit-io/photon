<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing\Fixtures;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\PhotonWorkflow;

/**
 * Workflow that pushes a command through the PhotonActivity dispatcher seam.
 * Used to assert that {@see \Init\Photon\VersionedState\Testing\FakeCommandBus}
 * captures dispatches issued from inside a runWorkflow() scope.
 */
final class DispatchingWorkflow extends PhotonWorkflow
{
    public function __construct(private readonly DispatchingActivity $activity) {}

    public function run(Command $command): string
    {
        $this->activity->fire($command);

        return 'dispatched';
    }
}

/**
 * Activity helper invoked by {@see DispatchingWorkflow}. Subclassing
 * PhotonActivity exposes the protected dispatch() helper which honors the
 * CONTAINER_DISPATCHER_KEY binding used by FakeCommandBus.
 */
final class DispatchingActivity extends PhotonActivity
{
    public function fire(Command $command): void
    {
        $this->dispatch($command);
    }
}
