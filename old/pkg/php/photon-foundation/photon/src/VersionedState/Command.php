<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Command base for the versioned-state CommandBus (slice #5 will consume).
 *
 * `expectedAggregateVersion`:
 *  - null  → skip optimistic-concurrency check (e.g. creating a new aggregate
 *            or issuing an admin override).
 *  - 0     → expect an empty stream (asserts aggregate does not yet exist).
 *  - int>0 → expect the aggregate to be at exactly that version.
 */
abstract class Command
{
    public function __construct(
        public readonly ?int $expectedAggregateVersion = null,
    ) {
        if ($expectedAggregateVersion !== null && $expectedAggregateVersion < 0) {
            throw new \InvalidArgumentException(sprintf(
                'expectedAggregateVersion must be null, 0, or a positive int; got %d.',
                $expectedAggregateVersion,
            ));
        }
    }
}
