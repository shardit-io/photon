<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\References\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationCreated extends Event
{
    public function __construct(
        public readonly string $publicationId,
        public readonly string $title,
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
