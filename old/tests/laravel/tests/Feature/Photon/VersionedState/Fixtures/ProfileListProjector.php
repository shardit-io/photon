<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Projector;

final class ProfileListProjector extends Projector
{
    /** @var array<int, string> */
    public array $seenRenames = [];

    public function applyProfileCreated(ProfileCreated $event): void
    {
        ProjectionListRow::query()->create([
            'profile_id' => $event->profileId,
            'name' => $event->name,
        ]);
    }

    public function applyProfileRenamed(ProfileRenamed $event): void
    {
        $this->seenRenames[] = $event->name;

        ProjectionListRow::query()
            ->where('profile_id', $event->profileId)
            ->update(['name' => $event->name]);
    }
}
