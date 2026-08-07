<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Result of EventStore::loadStreamFromSnapshot.
 *
 * Snapshot is null when no valid snapshot exists for the aggregate; in that
 * case `events` streams the full history from version 0. When non-null,
 * `events` contains only events with aggregate_version > snapshot.atAggregateVersion.
 *
 * @phpstan-type EventStream iterable<Event>
 */
final class HydratedStream
{
    /**
     * @param  iterable<Event>  $events
     */
    public function __construct(
        public readonly ?Snapshot $snapshot,
        public readonly iterable $events,
    ) {}
}
