<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class ProfileAuditImported extends LegacyDataImportedEvent
{
    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $legacyAuditId,
        public readonly string $eventName,
        public readonly array $actor,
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
