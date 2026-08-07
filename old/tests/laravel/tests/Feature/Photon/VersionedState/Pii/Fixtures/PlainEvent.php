<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Pii\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PlainEvent extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $note,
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
