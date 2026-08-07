<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;

/**
 * Read-only projection of a single aggregate_snapshots row.
 *
 * SnapshotStore::loadLatestValid only ever returns valid (non-invalidated)
 * rows so invalidated_at is intentionally absent from this DTO.
 *
 * @phpstan-type SnapshotPayload array<string, mixed>
 */
final class Snapshot
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly int $atAggregateVersion,
        public readonly array $payload,
        public readonly int $schemaVersion,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?int $coveredUntilAppendOrder = null,
        public readonly ?DateTimeImmutable $coveredUntilRecordedAt = null,
    ) {}
}
