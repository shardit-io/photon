<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class OrderPlaced extends Event
{
    /**
     * @param  array<string, mixed>  $customerSnapshot
     * @param  list<string>  $webhookUrls
     */
    public function __construct(
        public readonly string $orderId,
        public readonly string $orderNumber,
        public readonly string $currency,
        public readonly string $totalAmount,
        public readonly array $customerSnapshot,
        public readonly array $webhookUrls = [],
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
