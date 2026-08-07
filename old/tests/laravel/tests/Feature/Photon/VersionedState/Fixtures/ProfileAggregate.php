<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Aggregate;

final class ProfileAggregate extends Aggregate
{
    public string $name = '';

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileNameCorrected(ProfileNameCorrected $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileHealthChecked(ProfileHealthChecked $event): void
    {
        // no-op
    }

    protected function applyProfileCrdtPatched(ProfileCrdtPatched $event): void
    {
        // no-op
    }

    protected function applyProfileBoom(ProfileBoom $event): void
    {
        throw new \RuntimeException('boom');
    }

    protected function applyProfileNameDeeplyCorrected(ProfileNameDeeplyCorrected $event): void
    {
        $this->name = $event->name;
    }
}
