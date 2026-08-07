<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\References\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\InternalEvent;

final class PublicationHealthChecked extends Event implements InternalEvent
{
    public function __construct(
        public readonly string $healthCheck,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
