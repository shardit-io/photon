<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\LockMainBranch;
use Init\Photon\Profile\Events\ProfileMainBranchLocked;
use Init\Photon\VersionedState\EventStore;

final class LockMainBranchHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(LockMainBranch $command): void
    {
        $this->events->append(
            new ProfileMainBranchLocked(
                profileId: $command->profileId,
                locked: $command->locked,
                actor: $command->actor,
            ),
            Profile::TYPE,
            $command->profileId,
            $command->expectedAggregateVersion,
        );
    }
}
