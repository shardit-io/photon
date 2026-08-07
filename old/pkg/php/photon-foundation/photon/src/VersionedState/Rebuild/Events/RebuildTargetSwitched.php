<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class RebuildTargetSwitched extends Event
{
    public function __construct(
        public readonly string $projectionType,
        public readonly string $fromTarget,
        public readonly string $toTarget,
        public readonly DateTimeImmutable $switchedAt,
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
