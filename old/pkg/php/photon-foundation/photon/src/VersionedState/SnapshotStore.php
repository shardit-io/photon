<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Persists aggregate snapshots and their invalidation state.
 *
 * Operations are bound to the injected ConnectionInterface so callers
 * (notably EventStore::append) can invoke them inside an outer
 * DB::transaction and inherit its locks atomically.
 */
final class SnapshotStore
{
    public const TABLE = 'aggregate_snapshots';

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function save(
        string $aggregateType,
        string $aggregateId,
        int $atAggregateVersion,
        array $payload,
        int $schemaVersion,
        ?DateTimeImmutable $createdAt = null,
        ?int $coveredUntilAppendOrder = null,
        ?DateTimeImmutable $coveredUntilRecordedAt = null,
    ): void {
        $boundary = null;

        if (
            $createdAt === null
            || $coveredUntilAppendOrder === null
            || $coveredUntilRecordedAt === null
        ) {
            $boundary = $this->snapshotBoundary($aggregateType, $aggregateId, $atAggregateVersion);
        }

        $createdAt ??= $boundary['recordedAt'] ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $coveredUntilAppendOrder ??= $boundary['appendOrder'];
        $coveredUntilRecordedAt ??= $boundary['recordedAt'] ?? $createdAt;
        $timestamp = $createdAt
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
        $coveredTimestamp = $coveredUntilRecordedAt
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');

        $this->connection()->table(self::TABLE)->upsert(
            [[
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'at_aggregate_version' => $atAggregateVersion,
                'payload' => $this->encodeJson($payload),
                'schema_version' => $schemaVersion,
                'created_at' => $timestamp,
                'covered_until_append_order' => $coveredUntilAppendOrder,
                'covered_until_recorded_at' => $coveredTimestamp,
                'invalidated_at' => null,
            ]],
            ['aggregate_type', 'aggregate_id', 'at_aggregate_version'],
            [
                'payload',
                'schema_version',
                'created_at',
                'covered_until_append_order',
                'covered_until_recorded_at',
                'invalidated_at',
            ],
        );
    }

    public function loadLatestValid(string $aggregateType, string $aggregateId): ?Snapshot
    {
        return $this->hydrateSnapshot(
            $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('invalidated_at')
                ->orderByDesc('at_aggregate_version')
                ->limit(1)
                ->first(),
        );
    }

    public function loadLatestValidAtOrBeforeVersion(
        string $aggregateType,
        string $aggregateId,
        int $maxAggregateVersion,
    ): ?Snapshot {
        return $this->hydrateSnapshot(
            $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('invalidated_at')
                ->where('at_aggregate_version', '<=', $maxAggregateVersion)
                ->orderByDesc('at_aggregate_version')
                ->limit(1)
                ->first(),
        );
    }

    /**
     * @param  array<string, int>  $maxAggregateVersionsById
     * @return array<string, Snapshot>
     */
    public function loadLatestValidAtOrBeforeVersions(
        string $aggregateType,
        array $maxAggregateVersionsById,
    ): array {
        $aggregateIds = array_values(array_filter(array_map(
            static fn (string $aggregateId): string => trim($aggregateId),
            array_keys($maxAggregateVersionsById),
        )));

        if ($aggregateIds === []) {
            return [];
        }

        $snapshots = [];

        foreach (
            $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->whereIn('aggregate_id', $aggregateIds)
                ->whereNull('invalidated_at')
                ->orderBy('aggregate_id')
                ->orderByDesc('at_aggregate_version')
                ->orderByDesc('covered_until_append_order')
                ->get() as $row
        ) {
            $aggregateId = trim((string) $row->aggregate_id);

            if ($aggregateId === '' || isset($snapshots[$aggregateId])) {
                continue;
            }

            $maxAggregateVersion = $maxAggregateVersionsById[$aggregateId] ?? null;

            if ($maxAggregateVersion === null || (int) $row->at_aggregate_version > $maxAggregateVersion) {
                continue;
            }

            $snapshot = $this->hydrateSnapshot($row);

            if ($snapshot !== null) {
                $snapshots[$aggregateId] = $snapshot;
            }
        }

        return $snapshots;
    }

    /**
     * @param  array<string, int>  $maxAggregateVersionsById
     * @return array<string, Snapshot>
     */
    public function loadLatestValidAtOrBeforeVersionsCoveredByTime(
        string $aggregateType,
        array $maxAggregateVersionsById,
        DateTimeImmutable $upToTime,
    ): array {
        $aggregateIds = array_values(array_filter(array_map(
            static fn (string $aggregateId): string => trim($aggregateId),
            array_keys($maxAggregateVersionsById),
        )));

        if ($aggregateIds === []) {
            return [];
        }

        $snapshots = [];
        $cutoff = $upToTime
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');

        foreach (
            $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->whereIn('aggregate_id', $aggregateIds)
                ->whereNull('invalidated_at')
                ->where(function ($query) use ($cutoff): void {
                    $query
                        ->where('covered_until_recorded_at', '<=', $cutoff)
                        ->orWhereNull('covered_until_recorded_at');
                })
                ->orderBy('aggregate_id')
                ->orderByDesc('at_aggregate_version')
                ->orderByDesc('covered_until_append_order')
                ->get() as $row
        ) {
            $aggregateId = trim((string) $row->aggregate_id);

            if ($aggregateId === '' || isset($snapshots[$aggregateId])) {
                continue;
            }

            $maxAggregateVersion = $maxAggregateVersionsById[$aggregateId] ?? null;

            if ($maxAggregateVersion === null || (int) $row->at_aggregate_version > $maxAggregateVersion) {
                continue;
            }

            $snapshot = $this->hydrateSnapshot($row);

            if (
                $snapshot !== null
                && ($snapshot->coveredUntilRecordedAt ?? $snapshot->createdAt) <= $upToTime
            ) {
                $snapshots[$aggregateId] = $snapshot;
            }
        }

        return $snapshots;
    }

    /**
     * Mark all valid snapshots of the aggregate at_aggregate_version >= $fromAggregateVersion
     * as invalidated. Returns number of rows affected.
     */
    public function invalidateFrom(string $aggregateType, string $aggregateId, int $fromAggregateVersion): int
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        return $this->connection()->table(self::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->where('at_aggregate_version', '>=', $fromAggregateVersion)
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => $now]);
    }

    public function pruneInvalidated(int $keepDays, int $chunkSize = 100): int
    {
        if ($keepDays < 1) {
            throw new \InvalidArgumentException('Snapshot invalidation retention must be at least one day.');
        }

        if ($chunkSize < 1) {
            throw new \InvalidArgumentException('Snapshot invalidation prune chunk size must be at least one row.');
        }

        $cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify(sprintf('-%d days', $keepDays))
            ->format('Y-m-d H:i:s.u');
        $deleted = 0;

        while (true) {
            $batch = $this->connection()->table(self::TABLE)
                ->select('id')
                ->whereNotNull('invalidated_at')
                ->where('invalidated_at', '<', $cutoff)
                ->orderBy('invalidated_at')
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($batch === []) {
                break;
            }

            $deleted += $this->connection()->table(self::TABLE)
                ->whereIn('id', $batch)
                ->delete();
        }

        return $deleted;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function encodeJson(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function hydrateSnapshot(?object $row): ?Snapshot
    {
        if ($row === null) {
            return null;
        }

        $snapshot = new Snapshot(
            aggregateType: (string) $row->aggregate_type,
            aggregateId: (string) $row->aggregate_id,
            atAggregateVersion: (int) $row->at_aggregate_version,
            payload: $this->decodeJson($row->payload),
            schemaVersion: (int) $row->schema_version,
            createdAt: new DateTimeImmutable((string) $row->created_at, new DateTimeZone('UTC')),
            coveredUntilAppendOrder: is_numeric($row->covered_until_append_order ?? null)
                ? (int) $row->covered_until_append_order
                : null,
            coveredUntilRecordedAt: ($row->covered_until_recorded_at ?? null) === null
                ? null
                : new DateTimeImmutable((string) $row->covered_until_recorded_at, new DateTimeZone('UTC')),
        );

        return $this->resolveCoverageMetadata($snapshot);
    }

    private function resolveCoverageMetadata(Snapshot $snapshot): Snapshot
    {
        if (
            $snapshot->coveredUntilAppendOrder !== null
            && $snapshot->coveredUntilRecordedAt !== null
        ) {
            return $snapshot;
        }

        $boundary = $this->snapshotBoundary(
            $snapshot->aggregateType,
            $snapshot->aggregateId,
            $snapshot->atAggregateVersion,
        );

        $coveredUntilAppendOrder = $snapshot->coveredUntilAppendOrder;

        if ($coveredUntilAppendOrder === null) {
            $coveredUntilAppendOrder = $boundary['appendOrder'];
        }

        $coveredUntilRecordedAt = $snapshot->coveredUntilRecordedAt;

        if ($coveredUntilRecordedAt === null) {
            $coveredUntilRecordedAt = $boundary['recordedAt'];
        }

        if (
            $coveredUntilAppendOrder === $snapshot->coveredUntilAppendOrder
            && $coveredUntilRecordedAt == $snapshot->coveredUntilRecordedAt
        ) {
            return $snapshot;
        }

        return new Snapshot(
            aggregateType: $snapshot->aggregateType,
            aggregateId: $snapshot->aggregateId,
            atAggregateVersion: $snapshot->atAggregateVersion,
            payload: $snapshot->payload,
            schemaVersion: $snapshot->schemaVersion,
            createdAt: $snapshot->createdAt,
            coveredUntilAppendOrder: $coveredUntilAppendOrder,
            coveredUntilRecordedAt: $coveredUntilRecordedAt,
        );
    }

    /**
     * @return array{appendOrder:?int,recordedAt:?DateTimeImmutable}
     */
    private function snapshotBoundary(string $aggregateType, string $aggregateId, int $atAggregateVersion): array
    {
        $boundary = $this->connection()->table('photon_event_write_guards as guards')
            ->join('photon_events as events', 'events.event_id', '=', 'guards.event_id')
            ->select('guards.append_order', 'events.recorded_at')
            ->where('guards.bumps_aggregate_version', true)
            ->where('guards.guard_aggregate_type', $aggregateType)
            ->where('guards.guard_aggregate_id', $aggregateId)
            ->where('guards.guard_aggregate_version', $atAggregateVersion)
            ->orderByDesc('guards.append_order')
            ->limit(1)
            ->first();

        return [
            'appendOrder' => is_numeric($boundary->append_order ?? null)
                ? (int) $boundary->append_order
                : null,
            'recordedAt' => ($boundary->recorded_at ?? null) === null
                ? null
                : new DateTimeImmutable((string) $boundary->recorded_at, new DateTimeZone('UTC')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if ($raw === null || $raw === '') {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $raw, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
