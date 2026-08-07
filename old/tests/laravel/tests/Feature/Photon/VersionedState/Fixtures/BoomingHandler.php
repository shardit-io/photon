<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\EventStore;
use RuntimeException;

final class BoomingHandler
{
    public function __construct(private readonly EventStore $events) {}

    public function handle(CreateProfile $command): never
    {
        $this->events->append(
            new ProfileCreated(profileId: $command->profileId, name: $command->name),
            'profile',
            $command->profileId,
            $command->expectedAggregateVersion,
        );

        throw new RuntimeException('handler boom');
    }
}
