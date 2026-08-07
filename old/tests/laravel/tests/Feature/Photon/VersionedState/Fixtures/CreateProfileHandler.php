<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\EventStore;

final class CreateProfileHandler
{
    public function __construct(private readonly EventStore $events) {}

    public function handle(CreateProfile $command): string
    {
        $this->events->append(
            new ProfileCreated(profileId: $command->profileId, name: $command->name),
            'profile',
            $command->profileId,
            $command->expectedAggregateVersion,
        );

        return $command->profileId;
    }
}
