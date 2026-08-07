<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class DraftMarkedStale extends Event implements DoesNotIncrementAggregateVersion
{
    /**
     * @param  list<string>  $releasedChangedPaths
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $releaseId,
        public readonly string $staleSince,
        public readonly array $releasedChangedPaths = [],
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
