<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\InternalEvent;

final class FileFinalized extends Event implements InternalEvent
{
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly int $aggregateVersion,
        public readonly string $field,
        public readonly PermanentBlobReference $permanentBlob,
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
