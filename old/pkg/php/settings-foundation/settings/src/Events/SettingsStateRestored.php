<?php

declare(strict_types=1);

namespace Init\Settings\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class SettingsStateRestored extends Event
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $settingsId,
        public readonly string $revisionEventId,
        public readonly array $payload,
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
