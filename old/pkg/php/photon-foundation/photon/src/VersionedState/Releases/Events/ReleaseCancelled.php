<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ReleaseCancelled extends Event
{
    public function __construct(
        public readonly ?string $reason = null,
        public readonly ?DateTimeImmutable $cancelledAt = null,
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
