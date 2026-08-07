<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;

/**
 * In-memory command recorder for workflow / activity tests.
 *
 * Designed to be installed via PhotonActivity::CONTAINER_DISPATCHER_KEY
 * (a Closure binding) rather than swapping the {@see CommandBus}
 * itself — the production CommandBus is `final`, and the dispatcher key is
 * the published seam for exactly this purpose. The {@see asDispatcher()}
 * helper returns the closure to bind.
 *
 *     $bus = $this->bindFakeCommandBus(); // installs $bus->asDispatcher() under the key
 *     // …run activity…
 *     $bus->dispatched(); // commands captured in arrival order
 */
final class FakeCommandBus
{
    /** @var list<Command> */
    private array $dispatched = [];

    public function record(Command $command): void
    {
        $this->dispatched[] = $command;
    }

    /** @return list<Command> */
    public function dispatched(): array
    {
        return $this->dispatched;
    }

    public function reset(): void
    {
        $this->dispatched = [];
    }

    /**
     * @return \Closure(Command): void
     */
    public function asDispatcher(): \Closure
    {
        return function (Command $command): void {
            $this->record($command);
        };
    }
}
