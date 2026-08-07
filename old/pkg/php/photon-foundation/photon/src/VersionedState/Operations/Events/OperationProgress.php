<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class OperationProgress extends Event
{
    /**
     * @param  array<string, int>  $progress
     * @param  array<string, mixed>  $detail
     */
    public function __construct(
        public readonly array $progress,
        public readonly DateTimeImmutable $recordedAt,
        public readonly array $detail = [],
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
