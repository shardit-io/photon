<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;

final class NonActivityController
{
    public function __invoke(CommandBus $bus, Command $command): void
    {
        $bus->dispatch($command);
    }
}
