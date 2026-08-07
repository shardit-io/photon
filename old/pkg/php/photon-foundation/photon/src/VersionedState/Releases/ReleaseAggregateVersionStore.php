<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class ReleaseAggregateVersionStore
{
    public const TABLE = 'release_aggregate_versions';

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    public function lockAndReadVersion(string $releaseId, string $aggregateType, string $aggregateId): int
    {
        if ($this->connection()->transactionLevel() === 0) {
            throw new \LogicException('ReleaseAggregateVersionStore::lockAndReadVersion must be invoked inside a DB transaction.');
        }

        if ($this->connection()->getDriverName() === 'pgsql') {
            $key = implode(':', [$releaseId, $aggregateType, $aggregateId]);
            $this->connection()->select('SELECT pg_advisory_xact_lock(hashtext(?)) AS locked', [$key]);
        }

        $version = $this->connection()->table(self::TABLE)
            ->where('release_id', $releaseId)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->lockForUpdate()
            ->value('version');

        return $version === null ? 0 : max(0, (int) $version);
    }

    public function upsertVersion(string $releaseId, string $aggregateType, string $aggregateId, int $version): void
    {
        $timestamp = now()->utc()->format('Y-m-d H:i:s.u');

        $this->connection()->table(self::TABLE)->upsert(
            [[
                'release_id' => $releaseId,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'version' => max(0, $version),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]],
            ['release_id', 'aggregate_type', 'aggregate_id'],
            ['version', 'updated_at'],
        );
    }

    public function deleteRelease(string $releaseId): void
    {
        $this->connection()->table(self::TABLE)
            ->where('release_id', $releaseId)
            ->delete();
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
