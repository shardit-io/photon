<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ReleaseScheduled extends Event
{
    public function __construct(
        public readonly DateTimeImmutable $scheduledFor,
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
