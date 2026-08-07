<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Projector;

/**
 * Idempotent variant of {@see ProfileListProjector}. Uses updateOrCreate /
 * update so re-applying the same event leaves the read model in the same
 * shape — the contract ReplayTestCase.assertConvergesWithForwardPass() exists
 * to enforce.
 */
final class IdempotentProfileListProjector extends Projector
{
    public function applyProfileCreated(ProfileCreated $event): void
    {
        ProjectionListRow::query()->updateOrCreate(
            ['profile_id' => $event->profileId],
            ['name' => $event->name],
        );
    }

    public function applyProfileRenamed(ProfileRenamed $event): void
    {
        ProjectionListRow::query()
            ->where('profile_id', $event->profileId)
            ->update(['name' => $event->name]);
    }
}
