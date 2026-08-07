<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Events;

use Init\Photon\VersionedState\Event;

class ProfileUpdated extends Event
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
    ) {
        parent::__construct();
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
