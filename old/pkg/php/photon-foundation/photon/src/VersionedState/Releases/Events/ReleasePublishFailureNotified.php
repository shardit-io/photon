<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\InternalEvent;

final class ReleasePublishFailureNotified extends Event implements InternalEvent
{
    public function __construct(
        public readonly string $scheduledEventId,
        public readonly DateTimeImmutable $notifiedAt,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        if (trim($this->scheduledEventId) === '') {
            throw new \InvalidArgumentException('ReleasePublishFailureNotified requires a non-empty scheduledEventId.');
        }

        parent::__construct($eventId, self::markInternal($metadata));
    }

    public static function schemaVersion(): int
    {
        return 1;
    }

    private static function markInternal(?EventMetadata $metadata): EventMetadata
    {
        $metadata ??= new EventMetadata;

        if ($metadata->isInternal) {
            return $metadata;
        }

        return EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            ['is_internal' => true],
        ));
    }
}
