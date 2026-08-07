<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;

final class ProfileCrdtPatched extends Event implements DoesNotIncrementAggregateVersion
{
    public static function schemaVersion(): int
    {
        return 1;
    }
}
