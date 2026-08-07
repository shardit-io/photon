<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Temporal\PhotonActivity;

/**
 * Uses the supported PhotonActivity helpers rather than bypassing them.
 */
final class GoodActivity extends PhotonActivity
{
    public function __invoke(Command $cmd): void
    {
        $this->dispatch($cmd);
    }

    public function record(Event $event): void
    {
        $this->recordEvent($event, 'agg', 'id');
    }
}
