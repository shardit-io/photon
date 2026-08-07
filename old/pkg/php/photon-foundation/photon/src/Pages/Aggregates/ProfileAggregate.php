<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Aggregates;

use Init\Photon\Pages\Events\ProfileBranchCreated;
use Init\Photon\Pages\Events\ProfileUpdated;
use Init\Photon\VersionedState\Aggregate;

class ProfileAggregate extends Aggregate
{
    public string $name = '';

    protected function applyProfileBranchCreated(ProfileBranchCreated $event): void
    {
        // Logic to update aggregate state based on the event would go here.
    }

    protected function applyProfileUpdated(ProfileUpdated $event): void
    {
        $this->name = $event->name;
    }
}
