<?php

declare(strict_types=1);

namespace Init\Publication\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationStateRestored extends Event
{
    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly array $snapshot,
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
