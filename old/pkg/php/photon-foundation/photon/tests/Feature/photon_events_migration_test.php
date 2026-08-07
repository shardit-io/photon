<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\VersionedState\EventStore;

it('creates photon_events with required columns and indices, then rolls back cleanly', function (): void {
    expect(Schema::hasTable('photon_events'))->toBeTrue();
    expect(Schema::hasTable('photon_event_write_guards'))->toBeTrue();
    expect(Schema::hasTable('photon_event_partitions'))->toBeTrue();

    foreach ([
        'event_id', 'append_order', 'aggregate_type', 'aggregate_id', 'aggregate_version',
        'event_type', 'schema_version', 'payload', 'metadata',
        'parent_event_id', 'release_id', 'operation_id', 'correlation_id',
        'effective_at', 'recorded_at',
    ] as $column) {
        expect(Schema::hasColumn('photon_events', $column))->toBeTrue("missing column {$column}");
    }

    expect(Schema::hasTable('photon_event_append_orders'))->toBeFalse();

    expect(Schema::hasColumn('photon_events', 'tenant_id'))->toBeFalse();

    $indexNames = collect(Schema::getIndexes('photon_events'))
        ->pluck('name')
        ->all();

    foreach ([
        'photon_events_aggregate_lookup_idx',
        'photon_events_release_idx',
        'photon_events_operation_idx',
        'photon_events_operation_append_idx',
        'photon_events_correlation_idx',
        'photon_events_recorded_at_idx',
        'photon_events_publication_history_idx',
    ] as $expectedIndex) {
        expect($indexNames)->toContain($expectedIndex);
    }

    Artisan::call('migrate:rollback');
    expect(Schema::hasTable('photon_events'))->toBeFalse();

    Artisan::call('migrate:rollback');
    expect(Schema::hasTable('photon_events'))->toBeFalse();
});

it('stores payload and metadata as jsonb on postgres and enforces append_order as a sequence-backed non-null column', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('jsonb type assertion is postgres-specific.');
    }

    Artisan::call('migrate');

    $rows = DB::select(
        "select column_name, data_type, is_nullable, column_default
         from information_schema.columns
         where table_name = 'photon_events' and column_name in ('payload', 'metadata', 'append_order')",
    );

    $types = collect($rows)->mapWithKeys(fn ($r) => [$r->column_name => $r->data_type])->all();
    $appendOrder = collect($rows)->firstWhere('column_name', 'append_order');

    expect($types['payload'] ?? null)->toBe('jsonb');
    expect($types['metadata'] ?? null)->toBe('jsonb')
        ->and($appendOrder?->is_nullable ?? null)->toBe('NO')
        ->and((string) ($appendOrder?->column_default ?? ''))->toContain('photon_events_append_order_seq');
});

it('builds the publication history index online on postgres deployments', function (): void {
    $migration = require __DIR__.'/../../database/migrations/2026_05_14_000000_add_publication_history_index_to_photon_events_table.php';
    $source = file_get_contents((new ReflectionClass($migration))->getFileName());

    expect($migration->withinTransaction)->toBeFalse()
        ->and($source)->toContain('CREATE INDEX CONCURRENTLY IF NOT EXISTS photon_events_publication_history_idx')
        ->and($source)->toContain('DROP INDEX CONCURRENTLY IF EXISTS photon_events_publication_history_idx');
});

it('ships a reversible monthly partition migration for postgres deployments', function (): void {
    $migration = require __DIR__.'/../../database/migrations/2026_05_16_000000_enable_monthly_photon_event_partitions.php';
    $source = file_get_contents((new ReflectionClass($migration))->getFileName());

    expect($migration->withinTransaction)->toBeFalse()
        ->and($source)->toContain('PARTITION BY RANGE (recorded_at)')
        ->and($source)->toContain('PARTITION OF photon_events')
        ->and($source)->toContain('DROP TABLE photon_events CASCADE');
});

it('builds and attaches the imported-main lookup index for partitioned photon_events tables on postgres', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Partitioned index assertions are postgres-specific.');
    }

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect(photonEventsTableIsPartitioned())->toBeTrue();

    $mainBranchRecordedAt = photonEventsMigrationPartitionTimestamp(0);
    $profileIds = seedPhotonEventsImportedMainLookupRows($mainBranchRecordedAt);
    $migration = require __DIR__.'/../../database/migrations/2026_05_26_000000_add_profile_imported_main_branch_lookup_index_to_photon_events.php';

    $migration->down();

    $droppedCatalog = photonEventsImportedMainLookupIndexCatalog();

    expect($droppedCatalog['parent_exists'])->toBeFalse();

    foreach ($droppedCatalog['partitions'] as $partition) {
        expect($partition['child_index_exists'])->toBeFalse()
            ->and($partition['child_index_attached'])->toBeFalse();
    }

    $migration->up();
    DB::statement('ANALYZE photon_events');

    $restoredCatalog = photonEventsImportedMainLookupIndexCatalog();
    $plan = explainPhotonEventsImportedMainLookup($profileIds, forceIndexScan: true);

    expect($restoredCatalog['parent_exists'])->toBeTrue()
        ->and($restoredCatalog['partitions'])->not->toBeEmpty()
        ->and($plan)->toContain(photonEventsMigrationPartitionIndexNameForRecordedAt($mainBranchRecordedAt));

    foreach ($restoredCatalog['partitions'] as $partition) {
        expect($partition['child_index_exists'])->toBeTrue()
            ->and($partition['child_index_attached'])->toBeTrue();
    }
});

it('backs imported branch visibility lookups with the branch-name event index on postgres', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Partitioned index assertions are postgres-specific.');
    }

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect(photonEventsTableIsPartitioned())->toBeTrue();

    $draftRecordedAt = photonEventsMigrationPartitionTimestamp(900);
    $profileId = seedPhotonEventsImportedBranchVisibilityRows($draftRecordedAt, 'draft');
    $migration = require __DIR__.'/../../database/migrations/2026_06_03_000000_add_profile_imported_branch_visibility_lookup_index_to_photon_events.php';

    $migration->down();

    $droppedCatalog = photonEventsImportedBranchVisibilityIndexCatalog();

    expect($droppedCatalog['parent_exists'])->toBeFalse();

    foreach ($droppedCatalog['partitions'] as $partition) {
        expect($partition['child_index_exists'])->toBeFalse()
            ->and($partition['child_index_attached'])->toBeFalse();
    }

    $migration->up();
    DB::statement('ANALYZE photon_events');

    $restoredCatalog = photonEventsImportedBranchVisibilityIndexCatalog();
    $plan = explainPhotonEventsImportedBranchVisibilityLookup($profileId, 'draft', forceIndexScan: true);

    expect($restoredCatalog['parent_exists'])->toBeTrue()
        ->and($restoredCatalog['partitions'])->not->toBeEmpty()
        ->and($plan)->toContain(photonEventsMigrationBranchVisibilityIndexNameForRecordedAt($draftRecordedAt));

    foreach ($restoredCatalog['partitions'] as $partition) {
        expect($partition['child_index_exists'])->toBeTrue()
            ->and($partition['child_index_attached'])->toBeTrue();
    }
});

function photonEventsTableIsPartitioned(): bool
{
    $row = DB::selectOne(<<<'SQL'
        SELECT CASE WHEN relkind = 'p' THEN 1 ELSE 0 END AS is_partitioned
        FROM pg_class
        WHERE oid = 'photon_events'::regclass
        SQL);

    return $row !== null && (int) ($row->is_partitioned ?? 0) === 1;
}

function photonEventsMigrationPartitionTimestamp(int $offsetMinutes): string
{
    return now()
        ->startOfMonth()
        ->setTime(15, 0)
        ->addMinutes($offsetMinutes)
        ->format('Y-m-d H:i:s.u');
}

function photonEventsMigrationPartitionIndexNameForRecordedAt(string $recordedAt): string
{
    return photonEventsMigrationPartitionIndexName(
        'photon_events_'.date('Y_m', strtotime($recordedAt)),
    );
}

function photonEventsMigrationPartitionIndexName(string $partitionTableName): string
{
    return $partitionTableName.'_profile_imported_main_latest_idx';
}

function photonEventsMigrationBranchVisibilityIndexNameForRecordedAt(string $recordedAt): string
{
    return photonEventsMigrationBranchVisibilityIndexName(
        'photon_events_'.date('Y_m', strtotime($recordedAt)),
    );
}

function photonEventsMigrationBranchVisibilityIndexName(string $partitionTableName): string
{
    return $partitionTableName.'_profile_imported_branch_visibility_idx';
}

/**
 * @return list<string>
 */
function seedPhotonEventsImportedMainLookupRows(string $mainBranchRecordedAt): array
{
    $profileIds = [];

    foreach (range(1, 3) as $profileNumber) {
        $profileId = (string) Str::uuid7();
        $profileIds[] = $profileId;

        foreach (range(0, 250) as $offset) {
            $isMain = $offset === 250;
            $recordedAt = $isMain
                ? $mainBranchRecordedAt
                : photonEventsMigrationPartitionTimestamp(($profileNumber * 300) + $offset + 1);

            DB::table(EventStore::TABLE)->insert([
                'event_id' => (string) Str::uuid7(),
                'aggregate_type' => ProfileAggregate::TYPE,
                'aggregate_id' => $profileId,
                'aggregate_version' => 1000 + ($profileNumber * 1000) + $offset,
                'event_type' => ProfileBranchImported::class,
                'schema_version' => ProfileBranchImported::schemaVersion(),
                'payload' => json_encode([
                    'profileId' => $profileId,
                    'legacyBranchId' => (string) Str::uuid7(),
                    'releaseId' => (string) Str::uuid7(),
                    'profile' => [
                        'key' => 'migration-index-profile',
                        'name' => 'Migration Index Profile',
                        'status' => 'draft',
                        'active_branch' => 'main',
                        'main_branch_locked' => false,
                        'source' => ['type' => 'blank'],
                        'meta' => [],
                    ],
                    'branchName' => $isMain ? 'main' : sprintf('legacy-%d', $offset),
                    'branchState' => ProfileBranchImported::STATE_DRAFT,
                    'headRevisionId' => (string) Str::uuid7(),
                    'createdFromRevisionId' => (string) Str::uuid7(),
                    'isMain' => $isMain,
                    'isLocked' => false,
                    'directWritePolicy' => 'allow',
                    'createdBy' => ['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'],
                    'meta' => ['source' => 'legacy'],
                    'treeHash' => 'legacy-tree-hash',
                    'tree' => [],
                ], JSON_THROW_ON_ERROR),
                'metadata' => json_encode([
                    'parent_event_id' => null,
                    'correlation_id' => null,
                    'is_correction' => false,
                    'is_internal' => false,
                    'legacy_source' => 'legacy-profile-branch',
                    'imported_at' => $recordedAt,
                    'original_record_id' => null,
                    'is_legacy' => true,
                    'corrects_event_id' => null,
                    'restored_from' => null,
                    'command_id' => null,
                    'causation_id' => null,
                    'actor' => null,
                    'inverse_events' => [],
                    'body_locale' => null,
                    'erased' => false,
                    'erased_at' => null,
                    'erased_subject' => null,
                    'erased_fields' => [],
                ], JSON_THROW_ON_ERROR),
                'parent_event_id' => null,
                'release_id' => null,
                'operation_id' => null,
                'correlation_id' => null,
                'effective_at' => $recordedAt,
                'recorded_at' => $recordedAt,
                'bumps_aggregate_version' => true,
            ]);
        }
    }

    return $profileIds;
}

function seedPhotonEventsImportedBranchVisibilityRows(
    string $targetRecordedAt,
    string $targetBranchName,
): string {
    $profileId = (string) Str::uuid7();

    foreach (range(0, 250) as $offset) {
        $isTarget = $offset === 250;
        $recordedAt = $isTarget
            ? $targetRecordedAt
            : photonEventsMigrationPartitionTimestamp($offset + 1);

        DB::table(EventStore::TABLE)->insert([
            'event_id' => (string) Str::uuid7(),
            'aggregate_type' => ProfileAggregate::TYPE,
            'aggregate_id' => $profileId,
            'aggregate_version' => 5000 + $offset,
            'event_type' => ProfileBranchImported::class,
            'schema_version' => ProfileBranchImported::schemaVersion(),
            'payload' => json_encode([
                'profileId' => $profileId,
                'legacyBranchId' => (string) Str::uuid7(),
                'releaseId' => (string) Str::uuid7(),
                'profile' => [
                    'key' => 'visibility-index-profile',
                    'name' => 'Visibility Index Profile',
                    'status' => 'draft',
                    'active_branch' => 'main',
                    'main_branch_locked' => false,
                    'source' => ['type' => 'blank'],
                    'meta' => [],
                ],
                'branchName' => $isTarget ? $targetBranchName : sprintf('legacy-%d', $offset),
                'branchState' => ProfileBranchImported::STATE_DRAFT,
                'headRevisionId' => (string) Str::uuid7(),
                'createdFromRevisionId' => (string) Str::uuid7(),
                'isMain' => false,
                'isLocked' => false,
                'directWritePolicy' => 'allow',
                'createdBy' => ['id' => 'legacy-import', 'type' => 'system', 'label' => 'Legacy Import'],
                'meta' => ['source' => 'legacy'],
                'treeHash' => 'legacy-tree-hash',
                'tree' => [],
            ], JSON_THROW_ON_ERROR),
            'metadata' => json_encode([
                'parent_event_id' => null,
                'correlation_id' => null,
                'is_correction' => false,
                'is_internal' => false,
                'legacy_source' => 'legacy-profile-branch',
                'imported_at' => $recordedAt,
                'original_record_id' => null,
                'is_legacy' => true,
                'corrects_event_id' => null,
                'restored_from' => null,
                'command_id' => null,
                'causation_id' => null,
                'actor' => null,
                'inverse_events' => [],
                'body_locale' => null,
                'erased' => false,
                'erased_at' => null,
                'erased_subject' => null,
                'erased_fields' => [],
            ], JSON_THROW_ON_ERROR),
            'parent_event_id' => null,
            'release_id' => null,
            'operation_id' => null,
            'correlation_id' => null,
            'effective_at' => $recordedAt,
            'recorded_at' => $recordedAt,
            'bumps_aggregate_version' => true,
        ]);
    }

    return $profileId;
}

/**
 * @return array{
 *     parent_exists: bool,
 *     partitions: list<array{
 *         schema_name: string,
 *         table_name: string,
 *         child_index_name: string,
 *         child_index_exists: bool,
 *         child_index_attached: bool
 *     }>
 * }
 */
function photonEventsImportedMainLookupIndexCatalog(): array
{
    $parentIndex = DB::selectOne(<<<'SQL'
        SELECT 1
        FROM pg_indexes
        WHERE schemaname = current_schema()
          AND indexname = ?
        SQL, ['photon_events_profile_imported_main_latest_idx']);

    $partitions = collect(DB::select(<<<'SQL'
        SELECT child_namespace.nspname AS schema_name, child.relname AS table_name
        FROM pg_inherits
        INNER JOIN pg_class parent ON parent.oid = pg_inherits.inhparent
        INNER JOIN pg_class child ON child.oid = pg_inherits.inhrelid
        INNER JOIN pg_namespace child_namespace ON child_namespace.oid = child.relnamespace
        WHERE parent.oid = 'photon_events'::regclass
        ORDER BY child_namespace.nspname, child.relname
        SQL))
        ->map(function (object $partition): array {
            $schemaName = (string) $partition->schema_name;
            $tableName = (string) $partition->table_name;
            $childIndexName = photonEventsMigrationPartitionIndexName($tableName);

            $childIndexExists = DB::selectOne(<<<'SQL'
                SELECT 1
                FROM pg_indexes
                WHERE schemaname = ?
                  AND indexname = ?
                SQL, [$schemaName, $childIndexName]) !== null;

            $childIndexAttached = DB::selectOne(<<<'SQL'
                SELECT 1
                FROM pg_inherits
                WHERE inhparent = to_regclass(?)
                  AND inhrelid = to_regclass(?)
                SQL, [
                    'photon_events_profile_imported_main_latest_idx',
                    $schemaName.'.'.$childIndexName,
                ]) !== null;

            return [
                'schema_name' => $schemaName,
                'table_name' => $tableName,
                'child_index_name' => $childIndexName,
                'child_index_exists' => $childIndexExists,
                'child_index_attached' => $childIndexAttached,
            ];
        })
        ->values()
        ->all();

    return [
        'parent_exists' => $parentIndex !== null,
        'partitions' => $partitions,
    ];
}

/**
 * @return array{
 *     parent_exists: bool,
 *     partitions: list<array{
 *         schema_name: string,
 *         table_name: string,
 *         child_index_name: string,
 *         child_index_exists: bool,
 *         child_index_attached: bool
 *     }>
 * }
 */
function photonEventsImportedBranchVisibilityIndexCatalog(): array
{
    $parentIndex = DB::selectOne(<<<'SQL'
        SELECT 1
        FROM pg_indexes
        WHERE schemaname = current_schema()
          AND indexname = ?
        SQL, ['photon_events_profile_imported_branch_visibility_idx']);

    $partitions = collect(DB::select(<<<'SQL'
        SELECT child_namespace.nspname AS schema_name, child.relname AS table_name
        FROM pg_inherits
        INNER JOIN pg_class parent ON parent.oid = pg_inherits.inhparent
        INNER JOIN pg_class child ON child.oid = pg_inherits.inhrelid
        INNER JOIN pg_namespace child_namespace ON child_namespace.oid = child.relnamespace
        WHERE parent.oid = 'photon_events'::regclass
        ORDER BY child_namespace.nspname, child.relname
        SQL))
        ->map(function (object $partition): array {
            $schemaName = (string) $partition->schema_name;
            $tableName = (string) $partition->table_name;
            $childIndexName = photonEventsMigrationBranchVisibilityIndexName($tableName);

            $childIndexExists = DB::selectOne(<<<'SQL'
                SELECT 1
                FROM pg_indexes
                WHERE schemaname = ?
                  AND indexname = ?
                SQL, [$schemaName, $childIndexName]) !== null;

            $childIndexAttached = DB::selectOne(<<<'SQL'
                SELECT 1
                FROM pg_inherits
                WHERE inhparent = to_regclass(?)
                  AND inhrelid = to_regclass(?)
                SQL, [
                    'photon_events_profile_imported_branch_visibility_idx',
                    $schemaName.'.'.$childIndexName,
                ]) !== null;

            return [
                'schema_name' => $schemaName,
                'table_name' => $tableName,
                'child_index_name' => $childIndexName,
                'child_index_exists' => $childIndexExists,
                'child_index_attached' => $childIndexAttached,
            ];
        })
        ->values()
        ->all();

    return [
        'parent_exists' => $parentIndex !== null,
        'partitions' => $partitions,
    ];
}

/**
 * @param  list<string>  $profileIds
 */
function explainPhotonEventsImportedMainLookup(array $profileIds, bool $forceIndexScan = false): string
{
    $placeholders = implode(', ', array_fill(0, count($profileIds), '?'));
    $sql = <<<SQL
        EXPLAIN
        SELECT DISTINCT ON (aggregate_id) aggregate_id, payload
        FROM photon_events
        WHERE aggregate_type = ?
          AND aggregate_id IN ($placeholders)
          AND event_type = ?
          AND jsonb_extract_path_text(payload, 'branchName') = ?
        ORDER BY aggregate_id, append_order DESC
        SQL;

    $bindings = array_merge(
        [ProfileAggregate::TYPE],
        $profileIds,
        [ProfileBranchImported::class, 'main'],
    );

    if ($forceIndexScan) {
        DB::statement('SET enable_seqscan = off');
    }

    try {
        return collect(DB::select($sql, $bindings))
            ->map(static fn (object $row): string => (string) ($row->{'QUERY PLAN'} ?? ''))
            ->map(static fn (string $line): string => strtolower($line))
            ->implode("\n");
    } finally {
        if ($forceIndexScan) {
            DB::statement('SET enable_seqscan = on');
        }
    }
}

function explainPhotonEventsImportedBranchVisibilityLookup(
    string $profileId,
    string $branchName,
    bool $forceIndexScan = false,
): string {
    $sql = <<<SQL
        EXPLAIN
        SELECT 1
        FROM photon_events
        WHERE aggregate_type = ?
          AND aggregate_id = ?
          AND event_type = ?
          AND jsonb_extract_path_text(payload, 'branchName') = ?
        LIMIT 1
        SQL;

    $bindings = [
        ProfileAggregate::TYPE,
        $profileId,
        ProfileBranchImported::class,
        $branchName,
    ];

    if ($forceIndexScan) {
        DB::statement('SET enable_seqscan = off');
    }

    try {
        return collect(DB::select($sql, $bindings))
            ->map(static fn (object $row): string => (string) ($row->{'QUERY PLAN'} ?? ''))
            ->map(static fn (string $line): string => strtolower($line))
            ->implode("\n");
    } finally {
        if ($forceIndexScan) {
            DB::statement('SET enable_seqscan = on');
        }
    }
}
