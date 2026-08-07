<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class OperationReverted extends Event
{
    public function __construct(
        public readonly ?string $reason,
        public readonly DateTimeImmutable $completedAt,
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
