<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class InventoryAdjusted extends Event
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $productId,
        public readonly string $warehouseId,
        public readonly int $quantityDelta,
        public readonly ?string $note = null,
        public readonly array $meta = [],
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
