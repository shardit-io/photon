<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class DocumentLivePromoted extends Event
{
    /**
     * @param  array<string, mixed>  $documentPayload
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $documentPayload,
        public readonly string $releaseId,
        public readonly ?string $scopeId = null,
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
