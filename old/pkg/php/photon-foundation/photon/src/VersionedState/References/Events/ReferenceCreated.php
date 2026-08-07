<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\References\Binding;

/**
 * Reference aggregate created. Carries the full source/target/binding tuple
 * so a projector can write the projection row without consulting prior
 * events.
 */
final class ReferenceCreated extends Event
{
    public function __construct(
        public readonly string $referenceId,
        public readonly string $sourceAggregateType,
        public readonly string $sourceAggregateId,
        public readonly ?string $targetAggregateType,
        public readonly ?string $targetAggregateId,
        public readonly Binding $binding,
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
