<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Temporal\PhotonActivity;

/**
 * Reaches around the propagation helpers — both arms (CommandBus::dispatch
 * AND EventStore::append) — that ActivityDispatchContextRule must flag.
 */
final class BadActivity extends PhotonActivity
{
    public function __construct(
        private readonly CommandBus $bus,
        private readonly EventStore $events,
    ) {}

    public function dispatchDirectly(Command $cmd): void
    {
        $this->bus->dispatch($cmd);
    }

    public function appendDirectly(Event $event): void
    {
        $this->events->append($event, 'agg', 'id', 0);
    }
}
