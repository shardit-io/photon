<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;

final class OperationalGuards
{
    public const THROTTLE_LEASE_LOCK_NAMESPACE = 1886547823;

    public const THROTTLE_LEASE_LOCK_KEY = 1;

    public const TABLE = 'photon_rebuilds';

    public const LIVE_TARGETS_TABLE = 'photon_rebuild_live_targets';

    public const SNAPSHOT_MISMATCHES_TABLE = 'photon_rebuild_snapshot_mismatches';

    public const LIVE_TARGET_AGGREGATE_TYPE = 'rebuild_live_target';

    public const PHASE_PREPARED = 'prepared';

    public const PHASE_BACKFILL = 'backfill';

    public const PHASE_CATCH_UP = 'catch_up';

    public const PHASE_CAUGHT_UP = 'caught_up';

    public const PHASE_SWAPPED = 'swapped';

    public const PHASE_ALARMED = 'alarmed';

    public const PHASE_ROLLED_BACK = 'rolled_back';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly Connection $db,
        private readonly array $config,
    ) {}

    public function assertBulkOperationsAllowed(): void
    {
        $active = $this->connection()->table(self::TABLE)
            ->whereNotNull('lease_owner')
            ->where('lease_expires_at', '>', $this->formatTimestamp($this->now()))
            ->orderBy('lease_expires_at')
            ->first(['rebuild_operation_id', 'projection_type', 'target', 'lease_expires_at']);

        if ($active === null) {
            return;
        }

        throw new LogicException(sprintf(
            'Bulk operations are throttled by rebuild [%s] for projection [%s] targeting [%s] until [%s]. Retry after catch-up and swap complete.',
            (string) $active->rebuild_operation_id,
            (string) $active->projection_type,
            (string) $active->target,
            (string) $active->lease_expires_at,
        ));
    }

    public function assertCanStartRebuild(): void
    {
        $active = $this->connection()->table(self::TABLE)
            ->whereNotNull('lease_owner')
            ->where('lease_expires_at', '>', $this->formatTimestamp($this->now()))
            ->exists();

        if ($active) {
            throw new LogicException('Another rebuild currently owns the bulk-throttle lease. Wait for it to finish or expire before starting a new rebuild.');
        }
    }

    /**
     * @param  list<array{id:string,projection_type:string,subject_type:string,subject_id:string,snapshot_hash:string,replay_hash:string,details:string,checked_at:string}>  $rows
     */
    public function refreshSnapshotMismatches(string $projectionType, array $rows): void
    {
        $this->connection()->transaction(function () use ($projectionType, $rows): void {
            $this->connection()->table(self::SNAPSHOT_MISMATCHES_TABLE)
                ->where('projection_type', $projectionType)
                ->delete();

            if ($rows !== []) {
                $this->connection()->table(self::SNAPSHOT_MISMATCHES_TABLE)->insert($rows);
            }
        });
    }

    public function create(string $operationId, string $projectionType, string $sourceTarget, string $target): void
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)->insert([
            'rebuild_operation_id' => $operationId,
            'projection_type' => $projectionType,
            'source_target' => $sourceTarget,
            'target' => $target,
            'phase' => self::PHASE_PREPARED,
            'source_head_append_order' => null,
            'source_head_recorded_at' => null,
            'applied_append_order' => null,
            'applied_recorded_at' => null,
            'latest_lag_ms' => null,
            'lag_sampled_at' => null,
            'consecutive_non_decreasing_count' => 0,
            'lease_owner' => null,
            'lease_expires_at' => null,
            'swap_operation_id' => null,
            'alarm_reason' => null,
            'created_at' => $this->formatTimestamp($now),
            'updated_at' => $this->formatTimestamp($now),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function find(string $operationId): array
    {
        $row = $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->first();

        if ($row === null) {
            throw new LogicException(sprintf(
                'Rebuild [%s] was not found.',
                $operationId,
            ));
        }

        return $this->normalizeRow($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function acquireThrottleLease(string $operationId, string $owner): array
    {
        return $this->connection()->transaction(function () use ($operationId, $owner): array {
            $this->acquireThrottleLeaseMutex();

            $row = $this->connection()->table(self::TABLE)
                ->where('rebuild_operation_id', $operationId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new LogicException(sprintf(
                    'Rebuild [%s] was not found.',
                    $operationId,
                ));
            }

            $now = $this->now();
            $expiresAt = $now->add(new DateInterval(sprintf('PT%dS', $this->throttleLeaseSeconds())));

            $conflict = $this->connection()->table(self::TABLE)
                ->where('rebuild_operation_id', '!=', $operationId)
                ->whereNotNull('lease_owner')
                ->where('lease_expires_at', '>', $this->formatTimestamp($now))
                ->lockForUpdate()
                ->first(['rebuild_operation_id', 'projection_type']);

            if ($conflict !== null) {
                throw new LogicException(sprintf(
                    'Rebuild [%s] for projection [%s] already owns the bulk-throttle lease.',
                    (string) $conflict->rebuild_operation_id,
                    (string) $conflict->projection_type,
                ));
            }

            $this->connection()->table(self::TABLE)
                ->where('rebuild_operation_id', $operationId)
                ->update([
                    'lease_owner' => $owner,
                    'lease_expires_at' => $this->formatTimestamp($expiresAt),
                    'updated_at' => $this->formatTimestamp($now),
                ]);

            return $this->find($operationId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function releaseThrottleLease(string $operationId): array
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->update([
                'lease_owner' => null,
                'lease_expires_at' => null,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        return $this->find($operationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function releaseThrottleLeaseIfOwned(string $operationId, string $owner): array
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->where('lease_owner', $owner)
            ->update([
                'lease_owner' => null,
                'lease_expires_at' => null,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        return $this->find($operationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function recordBatch(string $operationId, string $phase, RebuildBatchResult $result, DateTimeImmutable $startedAt): array
    {
        $state = $this->find($operationId);
        $now = $this->now();
        $lagMs = $this->lagMilliseconds($result);
        $nextCount = $state['consecutive_non_decreasing_count'];

        if ($lagMs === null && $result->sourceHeadAppendOrder !== null) {
            return $this->alarm(
                $operationId,
                'Catch-up could not compute lag because the applied watermark is missing while source events still exist.',
            );
        }

        if ($lagMs !== null && $state['latest_lag_ms'] !== null) {
            $nextCount = $lagMs < $state['latest_lag_ms']
                ? 0
                : $state['consecutive_non_decreasing_count'] + 1;
        } elseif ($lagMs !== null) {
            $nextCount = 0;
        }

        $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->update([
                'phase' => $phase,
                'source_head_append_order' => $result->sourceHeadAppendOrder,
                'source_head_recorded_at' => $this->formatTimestampOrNull($result->sourceHeadRecordedAt),
                'applied_append_order' => $result->appliedAppendOrder,
                'applied_recorded_at' => $this->formatTimestampOrNull($result->appliedRecordedAt),
                'latest_lag_ms' => $lagMs,
                'lag_sampled_at' => $lagMs === null ? null : $this->formatTimestamp($now),
                'consecutive_non_decreasing_count' => $nextCount,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        if ($this->elapsedSeconds($startedAt, $now) > $this->maxDurationSeconds()) {
            return $this->alarm(
                $operationId,
                sprintf(
                    'Catch-up exceeded the maximum duration of %d seconds.',
                    $this->maxDurationSeconds(),
                ),
            );
        }

        if ($lagMs !== null && $nextCount >= $this->stalledIterations()) {
            return $this->alarm(
                $operationId,
                sprintf(
                    'Catch-up lag stopped decreasing for %d consecutive iterations.',
                    $nextCount,
                ),
            );
        }

        return $this->find($operationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function alarm(string $operationId, string $reason): array
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->update([
                'phase' => self::PHASE_ALARMED,
                'alarm_reason' => $reason,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        throw new LogicException($reason);
    }

    /**
     * @return array<string, mixed>
     */
    public function markSwapped(string $operationId, string $swapOperationId): array
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)
            ->where('rebuild_operation_id', $operationId)
            ->update([
                'phase' => self::PHASE_SWAPPED,
                'swap_operation_id' => $swapOperationId,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        return $this->find($operationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function markRolledBackBySwapOperation(string $swapOperationId): array
    {
        $now = $this->now();

        $this->connection()->table(self::TABLE)
            ->where('swap_operation_id', $swapOperationId)
            ->update([
                'phase' => self::PHASE_ROLLED_BACK,
                'updated_at' => $this->formatTimestamp($now),
            ]);

        $row = $this->connection()->table(self::TABLE)
            ->where('swap_operation_id', $swapOperationId)
            ->first();

        if ($row === null) {
            throw new LogicException(sprintf(
                'Swap operation [%s] is not linked to a rebuild row.',
                $swapOperationId,
            ));
        }

        return $this->normalizeRow($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function assertSwapAllowed(string $operationId): array
    {
        $state = $this->find($operationId);

        if ($state['swap_operation_id'] !== null) {
            throw new LogicException(sprintf(
                'Rebuild [%s] already has swap operation [%s].',
                $operationId,
                $state['swap_operation_id'],
            ));
        }

        if (! is_int($state['latest_lag_ms'])) {
            throw new LogicException('Swap refused because no lag sample has been recorded yet.');
        }

        if (! $state['lag_sampled_at'] instanceof DateTimeImmutable) {
            throw new LogicException('Swap refused because the latest lag sample timestamp is missing.');
        }

        $sampleAge = $this->elapsedSeconds($state['lag_sampled_at'], $this->now());

        if ($sampleAge > $this->lagSampleTtlSeconds()) {
            throw new LogicException(sprintf(
                'Swap refused because the latest lag sample is stale (%d seconds old, ttl %d seconds).',
                $sampleAge,
                $this->lagSampleTtlSeconds(),
            ));
        }

        if ($state['latest_lag_ms'] >= $this->swapLagMilliseconds()) {
            throw new LogicException(sprintf(
                'Swap refused because lag is %dms and must be below %dms.',
                $state['latest_lag_ms'],
                $this->swapLagMilliseconds(),
            ));
        }

        return $state;
    }

    public function stalledIterations(): int
    {
        return (int) ($this->config['stalled_iterations'] ?? 10);
    }

    public function maxDurationSeconds(): int
    {
        return (int) ($this->config['max_duration_seconds'] ?? 14400);
    }

    public function swapLagMilliseconds(): int
    {
        return (int) ($this->config['swap_lag_ms'] ?? 100);
    }

    public function lagSampleTtlSeconds(): int
    {
        return (int) ($this->config['lag_sample_ttl_seconds'] ?? 300);
    }

    public function throttleLeaseSeconds(): int
    {
        return (int) ($this->config['throttle_lease_seconds'] ?? 900);
    }

    public function snapshotValidationLimit(): int
    {
        return (int) (($this->config['snapshot_validation']['limit'] ?? 100));
    }

    public static function liveTargetAggregateId(string $projectionType): string
    {
        $hash = md5($projectionType);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 12, 4),
            substr($hash, 16, 4),
            substr($hash, 20, 12),
        );
    }

    private function lagMilliseconds(RebuildBatchResult $result): ?int
    {
        if ($result->sourceHeadRecordedAt === null) {
            return 0;
        }

        if ($result->appliedRecordedAt === null) {
            return null;
        }

        $diff = ((float) $result->sourceHeadRecordedAt->format('U.u')) - ((float) $result->appliedRecordedAt->format('U.u'));

        return max(0, (int) round($diff * 1000));
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeRow(object $row): array
    {
        return [
            'rebuild_operation_id' => (string) $row->rebuild_operation_id,
            'projection_type' => (string) $row->projection_type,
            'source_target' => (string) $row->source_target,
            'target' => (string) $row->target,
            'phase' => (string) $row->phase,
            'source_head_append_order' => $row->source_head_append_order === null ? null : (int) $row->source_head_append_order,
            'source_head_recorded_at' => $this->parseTimestamp($row->source_head_recorded_at),
            'applied_append_order' => $row->applied_append_order === null ? null : (int) $row->applied_append_order,
            'applied_recorded_at' => $this->parseTimestamp($row->applied_recorded_at),
            'latest_lag_ms' => $row->latest_lag_ms === null ? null : (int) $row->latest_lag_ms,
            'lag_sampled_at' => $this->parseTimestamp($row->lag_sampled_at),
            'consecutive_non_decreasing_count' => (int) $row->consecutive_non_decreasing_count,
            'lease_owner' => $row->lease_owner === null ? null : (string) $row->lease_owner,
            'lease_expires_at' => $this->parseTimestamp($row->lease_expires_at),
            'swap_operation_id' => $row->swap_operation_id === null ? null : (string) $row->swap_operation_id,
            'alarm_reason' => $row->alarm_reason === null ? null : (string) $row->alarm_reason,
        ];
    }

    private function parseTimestamp(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    private function elapsedSeconds(DateTimeInterface $from, DateTimeInterface $to): int
    {
        return max(0, (int) floor(((float) $to->format('U.u')) - ((float) $from->format('U.u'))));
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function formatTimestampOrNull(?DateTimeImmutable $timestamp): ?string
    {
        return $timestamp === null ? null : $this->formatTimestamp($timestamp);
    }

    private function connection(): Connection
    {
        return DB::connection($this->db->getName());
    }

    private function acquireThrottleLeaseMutex(): void
    {
        $driver = $this->connection()->getDriverName();

        if ($driver !== 'pgsql') {
            throw new LogicException(sprintf(
                'Bulk-throttle lease acquisition requires the pgsql driver; [%s] is not supported for this guard path.',
                $driver,
            ));
        }

        $lock = $this->connection()->selectOne(
            'SELECT pg_try_advisory_xact_lock(?, ?) AS locked',
            [self::THROTTLE_LEASE_LOCK_NAMESPACE, self::THROTTLE_LEASE_LOCK_KEY],
        );

        $locked = ($lock->locked ?? null) === true
            || ($lock->locked ?? null) === 1
            || ($lock->locked ?? null) === '1'
            || ($lock->locked ?? null) === 't';

        if (! $locked) {
            throw new LogicException('Another rebuild is currently acquiring the bulk-throttle lease. Retry after the active acquisition path finishes.');
        }
    }
}
