<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PriceChanged extends Event
{
    public function __construct(
        public readonly string $productId,
        public readonly int $basePriceAmount,
        public readonly ?int $manualPriceAmount,
        public readonly int $effectivePriceAmount,
        public readonly string $currency,
        public readonly string $pricingSource,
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
