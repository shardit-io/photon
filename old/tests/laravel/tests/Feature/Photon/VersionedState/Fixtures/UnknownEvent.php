<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Event;

final class UnknownEvent extends Event
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}
