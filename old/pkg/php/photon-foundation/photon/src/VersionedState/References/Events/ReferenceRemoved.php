<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

/**
 * Terminal event for a reference aggregate. The projection row is deleted;
 * the event log retains the full audit trail.
 */
final class ReferenceRemoved extends Event
{
    public function __construct(
        public readonly string $referenceId,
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
