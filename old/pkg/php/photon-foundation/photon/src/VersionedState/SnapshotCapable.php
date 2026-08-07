<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Opt-in interface for aggregates that participate in snapshotting.
 *
 * Aggregates that don't implement this interface are never snapshotted and
 * always rehydrate via full event replay.
 */
interface SnapshotCapable
{
    /**
     * @return array<string, mixed>
     */
    public function toSnapshotPayload(): array;

    /**
     * Reconstruct aggregate state from a previously-saved snapshot payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static;

    public static function snapshotSchemaVersion(): int;
}
