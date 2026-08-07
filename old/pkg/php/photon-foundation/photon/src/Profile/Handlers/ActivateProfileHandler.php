<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\ActivateProfile;
use Init\Photon\Profile\Events\ProfileActivated;
use Init\Photon\VersionedState\EventStore;

final class ActivateProfileHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(ActivateProfile $command): void
    {
        $this->events->append(
            new ProfileActivated(
                profileId: $command->profileId,
                activationKey: $command->activationKey,
                branchName: $command->branchName,
                revisionId: $command->revisionId,
                actor: $command->actor,
            ),
            Profile::TYPE,
            $command->profileId,
            $command->expectedAggregateVersion,
        );
    }
}
