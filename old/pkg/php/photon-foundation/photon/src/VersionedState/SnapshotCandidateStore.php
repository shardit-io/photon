<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class SnapshotCandidateStore
{
    public const TABLE = 'photon_snapshot_candidates';

    public function __construct(private readonly ConnectionInterface $db) {}

    public function markDirty(string $aggregateType, string $aggregateId, int $appendOrder): void
    {
        $timestamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->format('Y-m-d H:i:s.u');

        $this->connection()->table(self::TABLE)->upsert(
            [[
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'last_append_order' => $appendOrder,
                'queued_at' => $timestamp,
            ]],
            ['aggregate_type', 'aggregate_id'],
            ['last_append_order', 'queued_at'],
        );
    }

    /**
     * @return Generator<int, string>
     */
    public function aggregateIdsForType(string $aggregateType, ?int $limit = null): Generator
    {
        $query = $this->connection()->table(self::TABLE)
            ->select('aggregate_id')
            ->where('aggregate_type', $aggregateType)
            ->orderBy('last_append_order')
            ->orderBy('aggregate_id');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        foreach ($query->cursor() as $row) {
            $aggregateId = trim((string) ($row->aggregate_id ?? ''));

            if ($aggregateId === '') {
                continue;
            }

            yield $aggregateId;
        }
    }

    public function clear(string $aggregateType, string $aggregateId, ?int $upToAppendOrder = null): int
    {
        $query = $this->connection()->table(self::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId);

        if ($upToAppendOrder !== null) {
            $query->where('last_append_order', '<=', $upToAppendOrder);
        }

        return $query->delete();
    }

    public function hasCandidate(string $aggregateType, string $aggregateId): bool
    {
        return $this->connection()->table(self::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->exists();
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
