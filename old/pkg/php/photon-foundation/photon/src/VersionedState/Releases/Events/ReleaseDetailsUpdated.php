<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ReleaseDetailsUpdated extends Event
{
    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function __construct(
        public readonly string $name,
        public readonly array $dependsOnReleaseIds = [],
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
