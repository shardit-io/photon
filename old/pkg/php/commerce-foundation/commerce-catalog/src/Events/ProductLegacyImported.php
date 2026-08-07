<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Events;

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class ProductLegacyImported extends LegacyDataImportedEvent implements DoesNotIncrementAggregateVersion
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $productId,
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
