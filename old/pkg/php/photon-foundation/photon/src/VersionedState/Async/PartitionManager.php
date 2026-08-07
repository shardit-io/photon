<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;

final class PartitionManager
{
    public const TABLE = 'photon_event_partitions';

    public const STATE_HOT = 'hot';

    public const STATE_ARCHIVED = 'archived';

    public const STATE_PURGED = 'purged';

    public const STATE_ALARMED = 'alarmed';

    public function __construct(
        private readonly Connection $db,
        private readonly ColdStorageMover $coldStorage,
        private readonly array $config,
        ?Metrics $metrics = null,
    ) {
        $this->metrics = $metrics ?? new NullMetrics;
    }

    private readonly Metrics $metrics;

    /** @var list<array<string, mixed>>|null */
    private ?array $archivedPartitionStateCache = null;

    /** @var array<string, list<array<string, mixed>>> */
    private array $archiveRowsCache = [];

    public function rotate(bool $archiveDeferred = false): PartitionRotationResult
    {
        $this->clearArchiveCaches();
        $this->assertArchiveConfigIsUsable();

        $now = $this->now();
        $created = $this->ensureHotPartitions($now);
        $failures = [];
        $archived = [];
        $purged = [];
        $backfilledLegacyArchiveIndexes = 0;

        $this->syncObservedLiveMonths();

        if (! $archiveDeferred) {
            foreach ($this->archiveCandidates($now) as $partition) {
                try {
                    $archived[] = $this->archivePartition($partition);
                } catch (\Throwable $exception) {
                    $failures[] = ['partition' => $partition->key, 'message' => $exception->getMessage()];
                    $this->markAlarm($partition->key, $exception->getMessage(), $now);
                }
            }

            foreach ($this->purgeCandidates($now) as $partition) {
                try {
                    $purged[] = $this->purgePartition($partition, $now);
                } catch (\Throwable $exception) {
                    $failures[] = ['partition' => $partition->key, 'message' => $exception->getMessage()];
                    $this->markAlarm($partition->key, $exception->getMessage(), $now);
                }
            }

            try {
                $backfilledLegacyArchiveIndexes = $this->backfillArchivedSearchIndexes();
            } catch (\Throwable $exception) {
                $failures[] = ['partition' => null, 'message' => $exception->getMessage()];
            }
        }

        $alarms = $this->alarmMessages($now);
        $this->recordHealthMetrics($alarms);
        $this->clearArchiveCaches();

        return new PartitionRotationResult(
            createdHotPartitions: $created,
            archivedPartitions: $archived,
            purgedPartitions: $purged,
            failures: $failures,
            alarms: $alarms,
            backfilledLegacyArchiveIndexes: $backfilledLegacyArchiveIndexes,
            archiveDeferred: $archiveDeferred,
        );
    }

    public function assertMonthWritable(DateTimeInterface $recordedAt): void
    {
        $partition = PartitionMonth::fromDateTime($recordedAt);
        $state = $this->connection()->table(self::TABLE)
            ->where('partition_key', $partition->key)
            ->first(['state', 'archive_path', 'archived_at', 'purged_at']);

        if ($state === null) {
            return;
        }

        $hasColdOwnership = in_array((string) $state->state, [self::STATE_ARCHIVED, self::STATE_PURGED, self::STATE_ALARMED], true)
            || $state->archive_path !== null
            || $state->archived_at !== null
            || $state->purged_at !== null;

        if ($hasColdOwnership) {
            throw new \LogicException(sprintf(
                'Photon event partition [%s] is already cut over to cold storage or awaiting reconciliation; appends into cold months are forbidden.',
                $partition->key,
            ));
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function archivedPartitionState(): array
    {
        if ($this->archivedPartitionStateCache !== null) {
            return $this->archivedPartitionStateCache;
        }

        $this->archivedPartitionStateCache = $this->connection()->table(self::TABLE)
            ->where('state', self::STATE_ARCHIVED)
            ->whereNotNull('archive_path')
            ->orderBy('partition_key')
            ->get()
            ->map(fn (object $row): array => $this->normalizeStateRow($row))
            ->all();

        return $this->archivedPartitionStateCache;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function matchingArchivedPartitions(array $filters): array
    {
        $matching = [];

        foreach ($this->archivedPartitionState() as $index => $state) {
            $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];

            if ($this->searchIndexSupportsScopedDiscovery($searchIndex)) {
                if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                    continue;
                }

                $state = $this->materializeArchivedAppendOrderBoundsInCache($state, $filters);
                $this->archivedPartitionStateCache[$index] = $state;

                if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                    continue;
                }

                $matching[] = $state;

                continue;
            }

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: false)) {
                continue;
            }

            if (($filters['release_scope'] ?? null) !== 'null') {
                $matching[] = $state;

                continue;
            }

            $state = $this->materializeLegacyScopedSearchIndexInCache($state);
            $this->archivedPartitionStateCache[$index] = $state;

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                continue;
            }

            $state = $this->materializeArchivedAppendOrderBoundsInCache($state, $filters);
            $this->archivedPartitionStateCache[$index] = $state;

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                continue;
            }

            $matching[] = $state;
        }

        return $matching;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function matchingArchivedPartitionsForNullReleaseBulkDiscovery(array $filters): array
    {
        $matching = [];
        $unscopedManifestPartitionKeys = [];

        foreach ($this->archivedPartitionState() as $index => $state) {
            $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];

            if ($this->searchIndexSupportsScopedDiscovery($searchIndex)) {
                if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                    continue;
                }

                $state = $this->materializeArchivedAppendOrderBoundsInCache($state, $filters);
                $this->archivedPartitionStateCache[$index] = $state;

                if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                    continue;
                }

                $matching[] = $state;

                continue;
            }

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: false)) {
                continue;
            }

            $state = $this->materializeLegacyScopedSearchIndexInCache($state, allowRowFallback: false);
            $this->archivedPartitionStateCache[$index] = $state;

            if (! $this->searchIndexSupportsScopedDiscovery((array) ($state['search_index'] ?? []))) {
                $unscopedManifestPartitionKeys[] = (string) ($state['partition_key'] ?? '');

                continue;
            }

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                continue;
            }

            $state = $this->materializeArchivedAppendOrderBoundsInCache($state, $filters);
            $this->archivedPartitionStateCache[$index] = $state;

            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: true)) {
                continue;
            }

            $matching[] = $state;
        }

        if ($unscopedManifestPartitionKeys !== []) {
            throw new \LogicException(sprintf(
                'Null-release bulk as-of reads require archived scoped search indexes in either photon_event_partitions.search_index or the archive manifest. Run photon:partitions:rotate to normalize legacy archive manifests before retrying. Unscoped archived manifests: [%s].',
                implode(', ', array_values(array_filter($unscopedManifestPartitionKeys, static fn (string $partitionKey): bool => $partitionKey !== ''))),
            ));
        }

        return $matching;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function backfillArchivedSearchIndexes(array $filters = []): int
    {
        $updated = 0;

        foreach ($this->archivedPartitionState() as $index => $state) {
            if (! $this->partitionCouldMatch($state, $filters, strictScopedDiscovery: false)) {
                continue;
            }

            if ($this->searchIndexSupportsScopedDiscovery((array) ($state['search_index'] ?? []))) {
                continue;
            }

            $state = $this->upgradeArchivedSearchIndex($state);
            $this->archivedPartitionStateCache[$index] = $state;
            $updated++;
        }

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<array<string, mixed>>
     */
    public function archiveRows(array $state): array
    {
        $path = (string) ($state['archive_path'] ?? '');

        if ($path === '') {
            return [];
        }

        if (array_key_exists($path, $this->archiveRowsCache)) {
            return $this->archiveRowsCache[$path];
        }

        $archive = $this->coldArchive($state);
        $rows = is_array($archive['rows'] ?? null) ? $archive['rows'] : [];
        $this->archiveRowsCache[$path] = $rows;

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function coldArchive(array $state): array
    {
        $path = (string) ($state['archive_path'] ?? '');

        if ($path === '') {
            return ['rows' => []];
        }

        return $this->coldStorage->read($path);
    }

    /**
     * @return list<string>
     */
    private function ensureHotPartitions(DateTimeImmutable $now): array
    {
        $created = [];
        $months = max(0, (int) ($this->config['keep_future_months'] ?? 1));
        $cursor = PartitionMonth::fromDateTime($now);

        for ($offset = 0; $offset <= $months; $offset++) {
            $month = PartitionMonth::fromDateTime($cursor->startsAt->add(new DateInterval(sprintf('P%dM', $offset))));
            $this->ensurePhysicalPartition($month);
            $existing = $this->connection()->table(self::TABLE)->where('partition_key', $month->key)->exists();

            if (! $existing) {
                $created[] = $month->key;
                // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
                $this->connection()->table(self::TABLE)->insert([
                    'partition_key' => $month->key,
                    'month_starts_at' => $month->startsAt->format('Y-m-d H:i:s.u'),
                    'month_ends_at' => $month->endsAtExclusive->format('Y-m-d H:i:s.u'),
                    'state' => self::STATE_HOT,
                    'row_count' => 0,
                    'min_append_order' => null,
                    'max_append_order' => null,
                    'archive_path' => null,
                    'archive_checksum' => null,
                    'search_index' => json_encode([], JSON_THROW_ON_ERROR),
                    'verified_at' => null,
                    'archived_at' => null,
                    'purged_at' => null,
                    'alarm_reason' => null,
                    'health_checked_at' => $now->format('Y-m-d H:i:s.u'),
                    'created_at' => $now->format('Y-m-d H:i:s.u'),
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
            } else {
                // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
                $this->connection()->table(self::TABLE)
                    ->where('partition_key', $month->key)
                    ->update([
                        'state' => self::STATE_HOT,
                        'alarm_reason' => null,
                        'health_checked_at' => $now->format('Y-m-d H:i:s.u'),
                        'updated_at' => $now->format('Y-m-d H:i:s.u'),
                    ]);
            }
        }

        return $created;
    }

    private function ensurePhysicalPartition(PartitionMonth $month): void
    {
        if ($this->connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = sprintf('photon_events_%s', str_replace('-', '_', $month->key));

        try {
            $this->connection()->statement(sprintf(
                "CREATE TABLE IF NOT EXISTS %s PARTITION OF photon_events FOR VALUES FROM ('%s') TO ('%s')",
                $table,
                $month->startsAt->format('Y-m-d H:i:s'),
                $month->endsAtExclusive->format('Y-m-d H:i:s'),
            ));
        } catch (\Throwable $exception) {
            throw new \RuntimeException(sprintf(
                'Unable to ensure physical PostgreSQL partition [%s]: %s',
                $month->key,
                $exception->getMessage(),
            ), previous: $exception);
        }
    }

    private function syncObservedLiveMonths(): void
    {
        $observedMonths = $this->observedLiveMonths();

        if ($observedMonths === []) {
            return;
        }

        $now = $this->now();
        $keys = array_map(
            static fn (object $row): string => (string) $row->partition_key,
            $observedMonths,
        );
        $existingStates = $this->connection()->table(self::TABLE)
            ->whereIn('partition_key', $keys)
            ->get(['partition_key', 'state', 'row_count', 'min_append_order', 'max_append_order', 'archive_path', 'archived_at', 'purged_at'])
            ->mapWithKeys(static fn (object $row): array => [(string) $row->partition_key => $row])
            ->all();

        foreach ($observedMonths as $observedMonth) {
            $key = (string) $observedMonth->partition_key;
            $partition = PartitionMonth::fromKey($key);
            $existingState = $existingStates[$key] ?? null;
            $hasColdOwnership = $existingState !== null && (
                in_array((string) $existingState->state, [self::STATE_ARCHIVED, self::STATE_PURGED, self::STATE_ALARMED], true)
                || $existingState->archive_path !== null
                || $existingState->archived_at !== null
                || $existingState->purged_at !== null
            );

            if ($hasColdOwnership) {
                $this->markAlarm(
                    $key,
                    'Live photon_events rows remain inside a cold partition window; archive cutover must be retried.',
                    $now,
                );

                continue;
            }

            $deltaRowCount = (int) $observedMonth->row_count;
            $deltaMinAppendOrder = $observedMonth->min_append_order === null ? null : (int) $observedMonth->min_append_order;
            $deltaMaxAppendOrder = $observedMonth->max_append_order === null ? null : (int) $observedMonth->max_append_order;

            if ($existingState === null) {
                // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
                $this->connection()->table(self::TABLE)->insert([
                    'partition_key' => $key,
                    'month_starts_at' => $partition->startsAt->format('Y-m-d H:i:s.u'),
                    'month_ends_at' => $partition->endsAtExclusive->format('Y-m-d H:i:s.u'),
                    'state' => self::STATE_HOT,
                    'row_count' => $deltaRowCount,
                    'min_append_order' => $deltaMinAppendOrder,
                    'max_append_order' => $deltaMaxAppendOrder,
                    'archive_path' => null,
                    'archive_checksum' => null,
                    'search_index' => json_encode([], JSON_THROW_ON_ERROR),
                    'verified_at' => null,
                    'archived_at' => null,
                    'purged_at' => null,
                    'alarm_reason' => null,
                    'health_checked_at' => null,
                    'created_at' => $now->format('Y-m-d H:i:s.u'),
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);

                continue;
            }

            // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
            $this->connection()->table(self::TABLE)
                ->where('partition_key', $key)
                ->update([
                    'month_starts_at' => $partition->startsAt->format('Y-m-d H:i:s.u'),
                    'month_ends_at' => $partition->endsAtExclusive->format('Y-m-d H:i:s.u'),
                    'row_count' => $deltaRowCount,
                    'min_append_order' => $deltaMinAppendOrder,
                    'max_append_order' => $deltaMaxAppendOrder,
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
        }
    }

    /**
     * @return list<object{partition_key: string, row_count: int|string, min_append_order: int|string|null, max_append_order: int|string|null}>
     */
    private function observedLiveMonths(): array
    {
        $monthKeyExpression = $this->observedLiveMonthKeyExpression();

        return $this->connection()->table('photon_events')
            ->selectRaw(sprintf(
                '%s AS partition_key, COUNT(*) AS row_count, MIN(append_order) AS min_append_order, MAX(append_order) AS max_append_order',
                $monthKeyExpression,
            ))
            ->groupByRaw($monthKeyExpression)
            ->orderByRaw($monthKeyExpression)
            ->get()
            ->values()
            ->all();
    }

    private function observedLiveMonthKeyExpression(): string
    {
        return match ($this->connection()->getDriverName()) {
            'pgsql' => "to_char(recorded_at, 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', recorded_at)",
            default => throw new \LogicException(sprintf(
                'Partition rotation month aggregation is not implemented for [%s] connections.',
                $this->connection()->getDriverName(),
            )),
        };
    }

    /**
     * @return list<PartitionMonth>
     */
    private function archiveCandidates(DateTimeImmutable $now): array
    {
        $years = max(0, (int) ($this->config['archive_after_years'] ?? 0));

        if ($years === 0) {
            return [];
        }

        $cutoff = PartitionMonth::fromDateTime($now->sub(new DateInterval(sprintf('P%dY', $years))));

        return $this->connection()->table(self::TABLE)
            ->where('month_ends_at', '<=', $cutoff->startsAt->format('Y-m-d H:i:s.u'))
            ->where('row_count', '>', 0)
            ->where('state', self::STATE_HOT)
            ->orderBy('partition_key')
            ->get()
            ->map(fn (object $row): PartitionMonth => PartitionMonth::fromKey((string) $row->partition_key))
            ->all();
    }

    private function archivePartition(PartitionMonth $partition): string
    {
        $now = $this->now();
        $archive = $this->coldStorage->archive($partition);

        $this->connection()->transaction(function () use ($partition, $archive, $now): void {
            // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
            $this->connection()->table('photon_events')
                ->where('recorded_at', '>=', $partition->startsAt->format('Y-m-d H:i:s.u'))
                ->where('recorded_at', '<', $partition->endsAtExclusive->format('Y-m-d H:i:s.u'))
                ->delete();

            $hasLiveRows = $this->connection()->table('photon_events')
                ->where('recorded_at', '>=', $partition->startsAt->format('Y-m-d H:i:s.u'))
                ->where('recorded_at', '<', $partition->endsAtExclusive->format('Y-m-d H:i:s.u'))
                ->exists();

            if ($hasLiveRows) {
                throw new \RuntimeException(sprintf(
                    'Photon event partition [%s] still has live rows after archive cutover.',
                    $partition->key,
                ));
            }

            // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
            $this->connection()->table(self::TABLE)
                ->where('partition_key', $partition->key)
                ->update([
                    'state' => self::STATE_ARCHIVED,
                    'archive_path' => $archive->archivePath,
                    'archive_checksum' => $archive->checksum,
                    'search_index' => json_encode($archive->searchIndex, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'row_count' => $archive->rowCount,
                    'min_append_order' => $archive->minAppendOrder,
                    'max_append_order' => $archive->maxAppendOrder,
                    'verified_at' => $now->format('Y-m-d H:i:s.u'),
                    'archived_at' => $now->format('Y-m-d H:i:s.u'),
                    'alarm_reason' => null,
                    'health_checked_at' => $now->format('Y-m-d H:i:s.u'),
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
        });

        return $partition->key;
    }

    /**
     * @return list<PartitionMonth>
     */
    private function purgeCandidates(DateTimeImmutable $now): array
    {
        $years = max(0, (int) ($this->config['purge_after_years'] ?? 0));

        if ($years === 0) {
            return [];
        }

        $cutoff = PartitionMonth::fromDateTime($now->sub(new DateInterval(sprintf('P%dY', $years))));

        return $this->connection()->table(self::TABLE)
            ->where('month_ends_at', '<=', $cutoff->startsAt->format('Y-m-d H:i:s.u'))
            ->where('state', self::STATE_ARCHIVED)
            ->whereNotNull('archive_path')
            ->orderBy('partition_key')
            ->get()
            ->map(fn (object $row): PartitionMonth => PartitionMonth::fromKey((string) $row->partition_key))
            ->all();
    }

    private function purgePartition(PartitionMonth $partition, DateTimeImmutable $now): string
    {
        $archivePath = $this->connection()->table(self::TABLE)
            ->where('partition_key', $partition->key)
            ->value('archive_path');

        if (is_string($archivePath) && trim($archivePath) !== '') {
            $this->coldStorage->purge($archivePath);
        }

        // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
        $this->connection()->table(self::TABLE)
            ->where('partition_key', $partition->key)
            ->update([
                'state' => self::STATE_PURGED,
                'purged_at' => $now->format('Y-m-d H:i:s.u'),
                'health_checked_at' => $now->format('Y-m-d H:i:s.u'),
                'updated_at' => $now->format('Y-m-d H:i:s.u'),
            ]);

        return $partition->key;
    }

    private function markAlarm(string $partitionKey, string $reason, DateTimeImmutable $now): void
    {
        // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
        $this->connection()->table(self::TABLE)
            ->where('partition_key', $partitionKey)
            ->update([
                'state' => self::STATE_ALARMED,
                'alarm_reason' => $reason,
                'health_checked_at' => $now->format('Y-m-d H:i:s.u'),
                'updated_at' => $now->format('Y-m-d H:i:s.u'),
            ]);
    }

    /**
     * @return list<string>
     */
    private function alarmMessages(DateTimeImmutable $now): array
    {
        $staleAfterMinutes = max(1, (int) (($this->config['health']['stale_after_minutes'] ?? 180)));
        $staleCutoff = $now->sub(new DateInterval(sprintf('PT%dM', $staleAfterMinutes)));

        return $this->connection()->table(self::TABLE)
            ->where(function ($query) use ($staleCutoff): void {
                $query
                    ->whereNotNull('alarm_reason')
                    ->orWhere(function ($stale) use ($staleCutoff): void {
                        $stale->whereNotNull('archive_path')
                            ->where(function ($missingCheck) use ($staleCutoff): void {
                                $missingCheck
                                    ->whereNull('health_checked_at')
                                    ->orWhere('health_checked_at', '<', $staleCutoff->format('Y-m-d H:i:s.u'));
                            });
                    });
            })
            ->orderBy('partition_key')
            ->get(['partition_key', 'alarm_reason', 'health_checked_at'])
            ->map(function (object $row): string {
                if ($row->alarm_reason !== null) {
                    return sprintf('%s: %s', (string) $row->partition_key, (string) $row->alarm_reason);
                }

                return sprintf('%s: archive health is stale.', (string) $row->partition_key);
            })
            ->all();
    }

    private function recordHealthMetrics(array $alarms): void
    {
        $states = $this->connection()->table(self::TABLE)
            ->selectRaw('state, count(*) as aggregate_count')
            ->groupBy('state')
            ->get();

        foreach ($states as $state) {
            $this->metrics->gauge(MetricNames::PARTITION_MONTHS, (float) $state->aggregate_count, [
                'state' => (string) $state->state,
            ]);
        }

        $this->metrics->gauge(MetricNames::PARTITION_HEALTH, $alarms === [] ? 1.0 : 0.0, []);
    }

    private function assertArchiveConfigIsUsable(): void
    {
        $archiveYears = max(0, (int) ($this->config['archive_after_years'] ?? 0));

        if ($archiveYears === 0) {
            return;
        }

        $archiveConfig = (array) ($this->config['archive_storage'] ?? []);
        $disk = trim((string) ($archiveConfig['disk'] ?? ''));
        $prefix = trim((string) ($archiveConfig['prefix'] ?? ''));

        if ($disk === '' || $prefix === '') {
            throw new \LogicException('photon.versioned_state.partitions.archive_storage must define both disk and prefix before rotation can archive sealed months.');
        }
    }

    private function partitionCouldMatch(array $state, array $filters, bool $strictScopedDiscovery = true): bool
    {
        $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];

        if (($filters['append_order_gt'] ?? null) !== null) {
            $maxAppendOrder = is_numeric($state['max_append_order'] ?? null)
                ? (int) $state['max_append_order']
                : null;

            if ($maxAppendOrder !== null && $maxAppendOrder <= (int) $filters['append_order_gt']) {
                return false;
            }
        }

        if (
            $strictScopedDiscovery
            && ($filters['release_scope'] ?? null) === 'null'
            && ! in_array('null', (array) ($searchIndex['release_scopes'] ?? []), true)
        ) {
            return false;
        }

        foreach ([
            'aggregate_type' => 'aggregate_types',
            'aggregate_id' => 'aggregate_ids',
            'event_type' => 'event_types',
            'release_id' => 'release_ids',
            'operation_id' => 'operation_ids',
            'correlation_id' => 'correlation_ids',
        ] as $filterKey => $indexKey) {
            $value = $filters[$filterKey] ?? null;

            if ($value === null) {
                continue;
            }

            if (! in_array($value, $searchIndex[$indexKey] ?? [], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeStateRow(object $row): array
    {
        return [
            'partition_key' => (string) $row->partition_key,
            'state' => (string) $row->state,
            'archive_path' => $row->archive_path === null ? null : (string) $row->archive_path,
            'min_append_order' => is_numeric($row->min_append_order ?? null) ? (int) $row->min_append_order : null,
            'max_append_order' => is_numeric($row->max_append_order ?? null) ? (int) $row->max_append_order : null,
            'search_index' => is_string($row->search_index) ? json_decode($row->search_index, true, flags: JSON_THROW_ON_ERROR) : (array) $row->search_index,
            'alarm_reason' => $row->alarm_reason === null ? null : (string) $row->alarm_reason,
            'health_checked_at' => $row->health_checked_at === null ? null : (string) $row->health_checked_at,
        ];
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function connection(): Connection
    {
        return DB::connection($this->db->getName());
    }

    private function clearArchiveCaches(): void
    {
        $this->archivedPartitionStateCache = null;
        $this->archiveRowsCache = [];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function upgradeArchivedSearchIndex(array $state): array
    {
        $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];

        if ($this->searchIndexSupportsScopedDiscovery($searchIndex)) {
            return $state;
        }

        $rows = $this->archiveRows($state);
        $upgradedSearchIndex = ArchivedSearchIndex::fromRows($rows);
        $state['search_index'] = $upgradedSearchIndex;

        // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
        $this->connection()->table(self::TABLE)
            ->where('partition_key', $state['partition_key'])
            ->update([
                'search_index' => json_encode($upgradedSearchIndex, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'updated_at' => $this->now()->format('Y-m-d H:i:s.u'),
            ]);

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function materializeLegacyScopedSearchIndexInCache(array $state, bool $allowRowFallback = true): array
    {
        $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];

        if ($this->searchIndexSupportsScopedDiscovery($searchIndex)) {
            return $state;
        }

        $manifestSearchIndex = $this->legacyScopedSearchIndexFromArchiveManifest($state);

        if ($this->searchIndexSupportsScopedDiscovery($manifestSearchIndex)) {
            $state['search_index'] = $manifestSearchIndex;

            return $state;
        }

        if (! $allowRowFallback) {
            return $state;
        }

        $state['search_index'] = ArchivedSearchIndex::fromRows($this->archiveRows($state));

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function materializeArchivedAppendOrderBoundsInCache(array $state, array $filters): array
    {
        if (($filters['append_order_gt'] ?? null) === null) {
            return $state;
        }

        $minAppendOrder = is_numeric($state['min_append_order'] ?? null)
            ? (int) $state['min_append_order']
            : null;
        $maxAppendOrder = is_numeric($state['max_append_order'] ?? null)
            ? (int) $state['max_append_order']
            : null;

        if ($minAppendOrder !== null && $maxAppendOrder !== null) {
            return $state;
        }

        $rows = $this->archiveRows($state);
        $derivedMinAppendOrder = $rows === []
            ? null
            : (int) ($rows[0]['append_order'] ?? 0);
        $derivedMaxAppendOrder = null;
        if ($rows !== []) {
            $lastRow = $rows[array_key_last($rows)];
            $derivedMaxAppendOrder = (int) ($lastRow['append_order'] ?? 0);
        }

        if ($derivedMinAppendOrder === null && $derivedMaxAppendOrder === null) {
            return $state;
        }

        $state['min_append_order'] = $derivedMinAppendOrder;
        $state['max_append_order'] = $derivedMaxAppendOrder;

        // @phpstan-ignore-next-line partition lifecycle metadata is package-owned operational state.
        $this->connection()->table(self::TABLE)
            ->where('partition_key', $state['partition_key'])
            ->update([
                'min_append_order' => $derivedMinAppendOrder,
                'max_append_order' => $derivedMaxAppendOrder,
                'updated_at' => $this->now()->format('Y-m-d H:i:s.u'),
            ]);

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function legacyScopedSearchIndexFromArchiveManifest(array $state): array
    {
        $path = trim((string) ($state['archive_path'] ?? ''));

        if ($path === '') {
            return [];
        }

        $manifest = $this->coldStorage->readManifest($path);
        $searchIndex = $manifest['search_index'] ?? null;

        return is_array($searchIndex) ? $searchIndex : [];
    }

    /**
     * @param  array<string, mixed>  $searchIndex
     */
    private function searchIndexSupportsScopedDiscovery(array $searchIndex): bool
    {
        return array_key_exists('release_scopes', $searchIndex)
            && array_key_exists('null_release_aggregate_ids_by_type', $searchIndex)
            && array_key_exists('null_release_aggregate_min_effective_at_by_type', $searchIndex)
            && array_key_exists('null_release_partition_min_effective_at_by_type', $searchIndex);
    }
}
