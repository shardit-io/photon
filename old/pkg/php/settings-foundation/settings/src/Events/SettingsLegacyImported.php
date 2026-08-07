<?php

declare(strict_types=1);

namespace Init\Settings\Events;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class SettingsLegacyImported extends LegacyDataImportedEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $settingsId,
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
