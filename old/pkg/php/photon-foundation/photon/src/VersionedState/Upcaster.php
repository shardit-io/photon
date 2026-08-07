<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * One forward hop in an event-payload schema migration.
 *
 * Implementations transform a payload stored at $fromVersion into the shape
 * expected at $fromVersion + 1. The registry composes single hops in order
 * to migrate up to the current Event::schemaVersion() at read time.
 *
 * Upcasters operate on the payload array only; envelope fields
 * (event_id, metadata, aggregate_version, recorded_at, …) are preserved by
 * EventStore byte-for-byte.
 */
interface Upcaster
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function upcast(array $payload, int $fromVersion): array;
}
