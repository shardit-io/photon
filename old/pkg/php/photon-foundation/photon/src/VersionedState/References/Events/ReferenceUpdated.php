<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\References\Binding;

/**
 * Mutation of an existing reference: target and/or binding strategy are
 * re-set. Source coordinates stay fixed for the lifetime of the reference
 * aggregate.
 */
final class ReferenceUpdated extends Event
{
    public function __construct(
        public readonly string $referenceId,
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
