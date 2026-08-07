<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Async\ColdStorageMover;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\PartitionMonth;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditQuery;
use Init\Photon\VersionedState\Audit\ComplianceExporter;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Tests\TestCase;

abstract class PartitionRotationIsolatedTestCase extends TestCase
{
    protected function defineDatabaseMigrations(): void {}

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetPartitionRotationSchema();
        $this->migratePartitionRotationSchema();
        $this->configurePartitionArchiveDisk();

        app(EventTypeRegistry::class)->register(PartitionRotationFixtureEvent::class);
    }

    protected function ensurePartitionRotationFixtureMonth(DateTimeImmutable $recordedAt): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $month = PartitionMonth::fromDateTime($recordedAt);
        $table = sprintf('photon_events_%s', str_replace('-', '_', $month->key));

        DB::statement(sprintf(
            "CREATE TABLE IF NOT EXISTS %s PARTITION OF photon_events FOR VALUES FROM ('%s') TO ('%s')",
            $table,
            $month->startsAt->format('Y-m-d H:i:s'),
            $month->endsAtExclusive->format('Y-m-d H:i:s'),
        ));
    }

    /**
     * @return list<array{sql:string,bindings:list<mixed>}>
     */
    protected function capturePhotonEventSelects(callable $work): array
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $work();
        } finally {
            $queries = $connection->getQueryLog();
            $connection->disableQueryLog();
        }

        return array_values(array_filter(array_map(
            static fn (array $query): array => [
                'sql' => (string) $query['query'],
                'bindings' => $query['bindings'],
            ],
            $queries,
        ), static function (array $query): bool {
            return str_starts_with(strtolower($query['sql']), 'select')
                && str_contains($query['sql'], 'photon_events');
        }));
    }

    private function resetPartitionRotationSchema(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP TABLE IF EXISTS event_outbox CASCADE');
            DB::statement('DROP TABLE IF EXISTS photon_event_partitions CASCADE');
            DB::statement('DROP TABLE IF EXISTS photon_event_write_guards CASCADE');
            DB::statement('DROP TABLE IF EXISTS photon_events_unpartitioned_legacy CASCADE');
            DB::statement('DROP TABLE IF EXISTS photon_events CASCADE');
            DB::statement('DROP SEQUENCE IF EXISTS photon_events_append_order_seq CASCADE');

            return;
        }

        Schema::disableForeignKeyConstraints();

        foreach ([
            'event_outbox',
            'photon_event_partitions',
            'photon_event_write_guards',
            'photon_events_unpartitioned_legacy',
            'photon_events',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    private function migratePartitionRotationSchema(): void
    {
        foreach ([
            '/database/migrations/0001_create_photon_events_table.php',
            '/database/migrations/2026_05_14_000007_add_append_order_to_photon_events.php',
            '/database/migrations/2026_05_15_000007_create_event_outbox_table.php',
            '/database/migrations/2026_05_16_000000_enable_monthly_photon_event_partitions.php',
        ] as $relativePath) {
            $migration = require dirname(__DIR__, 4).$relativePath;
            $migration->up();
        }
    }

    private function configurePartitionArchiveDisk(): void
    {
        $root = sys_get_temp_dir().'/photon-partition-archive-tests-'.Str::uuid7();

        config()->set('filesystems.disks.partition-archive', [
            'driver' => 'local',
            'root' => $root,
        ]);
        config()->set('photon.versioned_state.partitions.archive_after_years', 1);
        config()->set('photon.versioned_state.partitions.purge_after_years', 10);
        config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
        config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');
    }
}

final class PartitionRotationTest extends PartitionRotationIsolatedTestCase
{
    public function test_archives_sealed_months_and_keeps_history_readable(): void
    {
        $recordedAt = new DateTimeImmutable('2020-02-14 10:00:00 UTC');
        $profileId = (string) Str::uuid7();
        $createdEventId = (string) Str::uuid7();
        $updatedEventId = (string) Str::uuid7();
        $correlationId = (string) Str::uuid7();

        $this->ensurePartitionRotationFixtureMonth($recordedAt);

        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent(
                profileId: $profileId,
                label: 'Created',
                eventId: $createdEventId,
                metadata: new EventMetadata(
                    actor: 'Admin:user-1|Alice',
                    correlationId: $correlationId,
                ),
            ),
            'profile',
            $profileId,
            0,
            new AppendContext(
                effectiveAt: $recordedAt,
                recordedAt: $recordedAt,
            ),
        );
        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent(
                profileId: $profileId,
                label: 'Updated',
                eventId: $updatedEventId,
                metadata: new EventMetadata(
                    actor: 'Admin:user-1|Alice',
                    correlationId: $correlationId,
                ),
            ),
            'profile',
            $profileId,
            1,
            new AppendContext(
                effectiveAt: $recordedAt->modify('+5 minutes'),
                recordedAt: $recordedAt->modify('+5 minutes'),
            ),
        );

        $result = app(PartitionManager::class)->rotate();
        $stream = iterator_to_array(app(EventStore::class)->loadStream('profile', $profileId));
        $audit = app(AuditQuery::class)->search(new AuditCriteria(correlationId: $correlationId))->get();
        $export = app(ComplianceExporter::class)->export(
            new AuditCriteria(
                recordedFrom: new DateTimeImmutable('2020-02-14 00:00:00 UTC'),
                recordedUntil: new DateTimeImmutable('2020-02-14 23:59:59 UTC'),
            ),
            'json',
        );
        $rows = json_decode($export->contents(), true, flags: JSON_THROW_ON_ERROR);

        self::assertContains('2020-02', $result->archivedPartitions);
        self::assertSame(0, DB::table('photon_events')->count());
        self::assertSame(
            PartitionManager::STATE_ARCHIVED,
            DB::table('photon_event_partitions')->where('partition_key', '2020-02')->value('state'),
        );
        self::assertCount(2, $stream);
        self::assertSame(
            [$createdEventId, $updatedEventId],
            array_map(static fn (Event $event): string => $event->eventId, $stream),
        );
        self::assertCount(2, $audit);
        self::assertSame([2, 1], $audit->pluck('append_order')->all());
        self::assertCount(2, $rows);
        self::assertSame([$createdEventId, $updatedEventId], array_column($rows, 'event_id'));
    }

    public function test_rotate_rebuilds_live_month_metadata_from_grouped_event_aggregation_and_preserves_archived_summaries(): void
    {
        $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
        $archivedMonth = $monthAnchor->sub(new DateInterval('P3M'));
        $liveMonth = $monthAnchor->sub(new DateInterval('P1M'))->setTime(10, 0);
        $currentMonth = $monthAnchor->setTime(11, 0);

        foreach (range(0, 18) as $monthsBack) {
            $this->ensurePartitionRotationFixtureMonth($monthAnchor->sub(new DateInterval(sprintf('P%dM', $monthsBack))));
        }

        for ($version = 0; $version < 64; $version++) {
            $profileId = (string) Str::uuid7();

            app(EventStore::class)->append(
                new PartitionRotationFixtureEvent($profileId, sprintf('Live row %d', $version)),
                'profile',
                $profileId,
                0,
                new AppendContext(
                    effectiveAt: $liveMonth->modify(sprintf('+%d minutes', $version)),
                    recordedAt: $liveMonth->modify(sprintf('+%d minutes', $version)),
                ),
            );
        }

        for ($version = 0; $version < 48; $version++) {
            $profileId = (string) Str::uuid7();

            app(EventStore::class)->append(
                new PartitionRotationFixtureEvent($profileId, sprintf('Current row %d', $version)),
                'profile',
                $profileId,
                0,
                new AppendContext(
                    effectiveAt: $currentMonth->modify(sprintf('+%d minutes', $version)),
                    recordedAt: $currentMonth->modify(sprintf('+%d minutes', $version)),
                ),
            );
        }

        $livePartition = PartitionMonth::fromDateTime($liveMonth);
        $currentPartition = PartitionMonth::fromDateTime($currentMonth);
        $archivedPartition = PartitionMonth::fromDateTime($archivedMonth);
        // @phpstan-ignore-next-line package rotation tests seed stale hot metadata directly.
        DB::table('photon_event_partitions')->insert([
            'partition_key' => $livePartition->key,
            'month_starts_at' => $livePartition->startsAt->format('Y-m-d H:i:s.u'),
            'month_ends_at' => $livePartition->endsAtExclusive->format('Y-m-d H:i:s.u'),
            'state' => PartitionManager::STATE_HOT,
            'row_count' => 3,
            'min_append_order' => 900,
            'max_append_order' => 901,
            'archive_path' => null,
            'archive_checksum' => null,
            'search_index' => json_encode([], JSON_THROW_ON_ERROR),
            'verified_at' => null,
            'archived_at' => null,
            'purged_at' => null,
            'alarm_reason' => null,
            'health_checked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // @phpstan-ignore-next-line package rotation tests seed stale hot metadata directly.
        DB::table('photon_event_partitions')->insert([
            'partition_key' => $currentPartition->key,
            'month_starts_at' => $currentPartition->startsAt->format('Y-m-d H:i:s.u'),
            'month_ends_at' => $currentPartition->endsAtExclusive->format('Y-m-d H:i:s.u'),
            'state' => PartitionManager::STATE_HOT,
            'row_count' => 4,
            'min_append_order' => 902,
            'max_append_order' => 903,
            'archive_path' => null,
            'archive_checksum' => null,
            'search_index' => json_encode([], JSON_THROW_ON_ERROR),
            'verified_at' => null,
            'archived_at' => null,
            'purged_at' => null,
            'alarm_reason' => null,
            'health_checked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // @phpstan-ignore-next-line package rotation tests seed partition metadata directly.
        DB::table('photon_event_partitions')->insert([
            'partition_key' => $archivedPartition->key,
            'month_starts_at' => $archivedPartition->startsAt->format('Y-m-d H:i:s.u'),
            'month_ends_at' => $archivedPartition->endsAtExclusive->format('Y-m-d H:i:s.u'),
            'state' => PartitionManager::STATE_ARCHIVED,
            'row_count' => 77,
            'min_append_order' => 701,
            'max_append_order' => 777,
            'archive_path' => 'photon-events/monthly/'.$archivedPartition->key.'.json',
            'archive_checksum' => 'checksum',
            'search_index' => json_encode([], JSON_THROW_ON_ERROR),
            'verified_at' => now(),
            'archived_at' => now(),
            'purged_at' => null,
            'alarm_reason' => null,
            'health_checked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $photonEventQueries = $this->capturePhotonEventSelects(
            static fn (): object => app(PartitionManager::class)->rotate(archiveDeferred: true),
        );
        $rotationSql = strtolower($photonEventQueries[0]['sql'] ?? '');
        $rotationBindings = $photonEventQueries[0]['bindings'] ?? [];
        $livePartitionState = DB::table('photon_event_partitions')->where('partition_key', $livePartition->key)->first();
        $currentPartitionState = DB::table('photon_event_partitions')->where('partition_key', $currentPartition->key)->first();
        $archivedState = DB::table('photon_event_partitions')->where('partition_key', $archivedPartition->key)->first();

        self::assertCount(1, $photonEventQueries);
        self::assertStringContainsString('count(*)', $rotationSql);
        self::assertStringContainsString('min(append_order)', $rotationSql);
        self::assertStringContainsString('max(append_order)', $rotationSql);
        self::assertStringContainsString('group by', $rotationSql);
        self::assertStringContainsString('order by', $rotationSql);
        self::assertStringContainsString('photon_events', $rotationSql);
        self::assertStringNotContainsString('union all', $rotationSql);
        self::assertStringNotContainsString('from only "photon_events_', $rotationSql);
        self::assertStringNotContainsString('select "recorded_at", "append_order"', $rotationSql);
        self::assertSame([], $rotationBindings);
        self::assertSame(PartitionManager::STATE_HOT, (string) ($livePartitionState->state ?? null));
        self::assertSame(64, (int) ($livePartitionState->row_count ?? 0));
        self::assertSame(1, (int) ($livePartitionState->min_append_order ?? 0));
        self::assertSame(64, (int) ($livePartitionState->max_append_order ?? 0));
        self::assertSame(PartitionManager::STATE_HOT, (string) ($currentPartitionState->state ?? null));
        self::assertSame(48, (int) ($currentPartitionState->row_count ?? 0));
        self::assertSame(65, (int) ($currentPartitionState->min_append_order ?? 0));
        self::assertSame(112, (int) ($currentPartitionState->max_append_order ?? 0));
        self::assertSame(PartitionManager::STATE_ARCHIVED, (string) ($archivedState->state ?? null));
        self::assertSame(77, (int) ($archivedState->row_count ?? 0));
        self::assertSame(701, (int) ($archivedState->min_append_order ?? 0));
        self::assertSame(777, (int) ($archivedState->max_append_order ?? 0));

        if (DB::connection()->getDriverName() === 'pgsql') {
            $plan = collect(DB::select('EXPLAIN '.$photonEventQueries[0]['sql'], $rotationBindings))
                ->pluck('QUERY PLAN')
                ->implode("\n");

            self::assertStringContainsString('Aggregate', $plan);
            self::assertStringContainsString('photon_events', $plan);
        }
    }

    public function test_rotate_keeps_utc_month_grouping_under_a_non_utc_postgresql_session(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            self::markTestSkipped('This regression exercises the PostgreSQL month-key expression.');
        }

        $boundaryRecordedAt = new DateTimeImmutable('2026-05-01 00:30:00 UTC');
        $profileId = (string) Str::uuid7();

        $this->ensurePartitionRotationFixtureMonth($boundaryRecordedAt);

        DB::statement("SET TIME ZONE 'Asia/Almaty'");

        try {
            app(EventStore::class)->append(
                new PartitionRotationFixtureEvent($profileId, 'UTC boundary row'),
                'profile',
                $profileId,
                0,
                new AppendContext(effectiveAt: $boundaryRecordedAt, recordedAt: $boundaryRecordedAt),
            );

            app(PartitionManager::class)->rotate(archiveDeferred: true);
        } finally {
            DB::statement("SET TIME ZONE 'UTC'");
        }

        $mayPartition = DB::table('photon_event_partitions')->where('partition_key', '2026-05')->first(['row_count']);
        $aprilPartition = DB::table('photon_event_partitions')->where('partition_key', '2026-04')->first(['row_count']);

        self::assertSame(1, (int) ($mayPartition->row_count ?? 0));
        self::assertNull($aprilPartition);
    }

    public function test_rotate_alarms_cold_partitions_with_live_rows_and_reader_surfaces_fail_closed(): void
    {
        $archivedMonth = new DateTimeImmutable('2023-02-01 10:00:00 UTC');
        $currentMonth = new DateTimeImmutable('first day of this month 09:00:00 UTC');
        $profileId = (string) Str::uuid7();
        $createdEventId = (string) Str::uuid7();
        $updatedEventId = (string) Str::uuid7();
        $correlationId = (string) Str::uuid7();
        $hotProfileId = (string) Str::uuid7();

        $this->ensurePartitionRotationFixtureMonth($archivedMonth);
        $this->ensurePartitionRotationFixtureMonth($currentMonth);

        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent(
                profileId: $profileId,
                label: 'Archived leak A',
                eventId: $createdEventId,
                metadata: new EventMetadata(
                    actor: 'Admin:user-1|Alice',
                    correlationId: $correlationId,
                ),
            ),
            'profile',
            $profileId,
            0,
            new AppendContext(effectiveAt: $archivedMonth, recordedAt: $archivedMonth),
        );
        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent(
                profileId: $profileId,
                label: 'Archived leak B',
                eventId: $updatedEventId,
                metadata: new EventMetadata(
                    actor: 'Admin:user-1|Alice',
                    correlationId: $correlationId,
                ),
            ),
            'profile',
            $profileId,
            1,
            new AppendContext(
                effectiveAt: $archivedMonth->modify('+5 minutes'),
                recordedAt: $archivedMonth->modify('+5 minutes'),
            ),
        );
        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent($hotProfileId, 'Current watermark row'),
            'profile',
            $hotProfileId,
            0,
            new AppendContext(effectiveAt: $currentMonth, recordedAt: $currentMonth),
        );

        app(PartitionManager::class)->rotate(archiveDeferred: true);

        $partition = PartitionMonth::fromDateTime($archivedMonth);
        $archive = app(ColdStorageMover::class)->archive($partition);

        // @phpstan-ignore-next-line package rotation tests simulate a torn archive cutover directly.
        DB::table('photon_event_partitions')
            ->where('partition_key', $partition->key)
            ->update([
                'state' => PartitionManager::STATE_ARCHIVED,
                'row_count' => $archive->rowCount,
                'min_append_order' => $archive->minAppendOrder,
                'max_append_order' => $archive->maxAppendOrder,
                'archive_path' => $archive->archivePath,
                'archive_checksum' => $archive->checksum,
                'search_index' => json_encode($archive->searchIndex, JSON_THROW_ON_ERROR),
                'verified_at' => now(),
                'archived_at' => now(),
                'purged_at' => null,
                'alarm_reason' => null,
                'health_checked_at' => now(),
                'updated_at' => now(),
            ]);

        $laterHotProfileId = (string) Str::uuid7();
        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent($laterHotProfileId, 'Later hot row'),
            'profile',
            $laterHotProfileId,
            0,
            new AppendContext(
                effectiveAt: $currentMonth->modify('+15 minutes'),
                recordedAt: $currentMonth->modify('+15 minutes'),
            ),
        );

        $result = app(PartitionManager::class)->rotate(archiveDeferred: true);
        $state = DB::table('photon_event_partitions')->where('partition_key', $partition->key)->first(['state', 'alarm_reason']);
        $stream = iterator_to_array(app(EventStore::class)->loadStream('profile', $profileId));
        $audit = app(AuditQuery::class)->search(new AuditCriteria(correlationId: $correlationId))->get();
        $export = app(ComplianceExporter::class)->export(
            new AuditCriteria(
                recordedFrom: new DateTimeImmutable('2023-02-01 00:00:00 UTC'),
                recordedUntil: new DateTimeImmutable('2023-02-01 23:59:59 UTC'),
            ),
            'json',
        );
        $rows = json_decode($export->contents(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([], $result->archivedPartitions);
        self::assertSame(PartitionManager::STATE_ALARMED, (string) ($state->state ?? null));
        self::assertStringContainsString('archive cutover must be retried', (string) ($state->alarm_reason ?? ''));
        self::assertCount(2, $stream);
        self::assertSame(
            [$createdEventId, $updatedEventId],
            array_map(static fn (Event $event): string => $event->eventId, $stream),
        );
        self::assertCount(2, $audit);
        self::assertCount(2, $rows);
        self::assertSame([$createdEventId, $updatedEventId], array_column($rows, 'event_id'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('awaiting reconciliation');

        app(EventStore::class)->append(
            new PartitionRotationFixtureEvent($profileId, 'Rejected append'),
            'profile',
            $profileId,
            2,
            new AppendContext(
                effectiveAt: $archivedMonth->modify('+10 minutes'),
                recordedAt: $archivedMonth->modify('+10 minutes'),
            ),
        );
    }
}

final class PartitionRotationFixtureEvent extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $label,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
