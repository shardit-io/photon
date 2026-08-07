<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for aggregate commands that must authorize or validate against a
 * cheap read-model source before any event-store version preflight occurs.
 *
 * EventStore::append() still enforces expectedAggregateVersion, so commands
 * implementing this interface retain optimistic concurrency without paying
 * an unconditional photon_events read during CommandBus dispatch.
 */
interface DefersExpectedVersionCheck {}
