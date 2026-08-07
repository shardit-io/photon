<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Sagas\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\InternalEvent;

final class PaymentRefunded extends Event implements InternalEvent
{
    use MarksInternalSagaEvent;

    public function __construct(
        public readonly string $chargeId,
        public readonly string $refundId,
        public readonly string $reason,
        public readonly DateTimeImmutable $refundedAt,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, self::markInternal($metadata));
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
