<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\EventStore;

final class RenameProfileHandler
{
    public function __construct(private readonly EventStore $events) {}

    public function handle(RenameProfile $command): void
    {
        $this->events->append(
            new ProfileRenamed(profileId: $command->profileId, name: $command->name),
            'profile',
            $command->profileId,
            $command->expectedAggregateVersion,
        );
    }
}
