<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for events whose application MUST NOT advance the aggregate's
 * optimistic-concurrency version counter.
 *
 * Per ADR-0008 the non-incrementing categories are: correction events,
 * internal/system-emitted events, and CRDT-body events. Any new category
 * implements this marker directly — Aggregate::apply has a single hook.
 */
interface DoesNotIncrementAggregateVersion {}
