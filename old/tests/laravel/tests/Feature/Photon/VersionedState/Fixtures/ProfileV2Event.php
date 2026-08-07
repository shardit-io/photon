<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

/**
 * Test fixture: an event whose current shape is schema_version=2.
 * The corresponding v1→v2 upcaster lives in {@see ProfileV1ToV2Upcaster}.
 */
final class ProfileV2Event extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}
