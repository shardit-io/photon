<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\InternalEvent;

final class ProfileHealthChecked extends Event implements InternalEvent
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}
