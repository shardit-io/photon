<?php

declare(strict_types=1);

namespace Init\Publication\Events;

use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationCorrected extends CorrectionEvent
{
    /**
     * @param  array<string, mixed>  $replacementPayload
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly string $correctedEventId,
        public readonly string $correctedEventType,
        public readonly array $replacementPayload,
        public readonly string $reason,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        if (trim($this->reason) === '') {
            throw new \InvalidArgumentException('PublicationCorrected requires a non-empty reason.');
        }

        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
