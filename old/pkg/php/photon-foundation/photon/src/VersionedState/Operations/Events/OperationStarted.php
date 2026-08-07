<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Operations\Reversibility;

final class OperationStarted extends Event
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $parameters,
        public readonly Reversibility $reversibility,
        public readonly string $actor,
        public readonly ?string $parentOperationId,
        public readonly DateTimeImmutable $startedAt,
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
