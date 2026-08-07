<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class DraftConflictResolved extends Event
{
    /**
     * @param  array<string, mixed>  $draftPayload
     * @param  list<string>  $draftChangedPaths
     * @param  list<string>  $releasedChangedPaths
     * @param  array<string, string>  $fieldSelections
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly ?string $releaseId,
        public readonly string $slug,
        public readonly array $draftPayload,
        public readonly string $rebasedToEventId,
        public readonly array $draftChangedPaths,
        public readonly array $releasedChangedPaths,
        public readonly array $fieldSelections,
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
