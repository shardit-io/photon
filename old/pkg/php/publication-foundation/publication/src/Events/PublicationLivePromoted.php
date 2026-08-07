<?php

declare(strict_types=1);

namespace Init\Publication\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationLivePromoted extends Event
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly string $entityCode,
        public readonly string $slug,
        public readonly array $payload,
        public readonly string $releaseId,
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
