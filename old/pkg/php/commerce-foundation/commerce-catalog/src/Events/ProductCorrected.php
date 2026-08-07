<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Events;

use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\EventMetadata;

final class ProductCorrected extends CorrectionEvent
{
    /**
     * @param  array<string, mixed>  $replacementPayload
     * @param  class-string  $correctedEventType
     */
    public function __construct(
        public readonly string $productId,
        public readonly string $correctedEventId,
        public readonly string $correctedEventType,
        public readonly int $correctedAggregateVersion,
        public readonly array $replacementPayload,
        public readonly string $reason,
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
