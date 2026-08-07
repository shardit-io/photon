<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Maps an aggregate_type string to its Aggregate FQCN.
 *
 * Used by EventStore::append to drive lazy snapshot creation: when an
 * aggregate is registered AND its class implements SnapshotCapable, the
 * store will replay the post-append stream and persist a snapshot whenever
 * the threshold boundary is crossed. Aggregates that aren't registered
 * (or aren't SnapshotCapable) simply skip snapshotting — full replay is
 * always the safe fallback.
 */
final class AggregateRegistry
{
    /** @var array<string, class-string<Aggregate>> */
    private array $map = [];

    /**
     * @param  class-string<Aggregate>  $aggregateClass
     */
    public function register(string $aggregateType, string $aggregateClass): void
    {
        $this->map[$aggregateType] = $aggregateClass;
    }

    /**
     * @return class-string<Aggregate>|null
     */
    public function classFor(string $aggregateType): ?string
    {
        return $this->map[$aggregateType] ?? null;
    }
}
