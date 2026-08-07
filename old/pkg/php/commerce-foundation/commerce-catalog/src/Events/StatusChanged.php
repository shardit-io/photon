<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class StatusChanged extends Event
{
    public function __construct(
        public readonly string $productId,
        public readonly string $status,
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
