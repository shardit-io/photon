<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Projectors;

use Init\Photon\Pages\Events\ProfileUpdated;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\VersionedState\Projector;

class ProfileViewProjector extends Projector
{
    protected function applyProfileUpdated(ProfileUpdated $event): void
    {
        ProfileView::query()->whereKey($event->id)->update([
            'name' => $event->name,
        ]);
    }
}
