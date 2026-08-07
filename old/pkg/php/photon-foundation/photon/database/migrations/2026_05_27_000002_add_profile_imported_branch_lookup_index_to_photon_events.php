<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Events\ProfileBranchImported;

return new class extends Migration
{
    public $withinTransaction = false;

    private const INDEX_NAME = 'photon_events_profile_imported_branch_latest_idx';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        if (! $this->photonEventsIsPartitioned()) {
            DB::statement(sprintf(
                'CREATE INDEX CONCURRENTLY IF NOT EXISTS %s ON photon_events ((%s), append_order DESC) INCLUDE (payload) WHERE %s',
                $this->quoteIdentifier(self::INDEX_NAME),
                $this->legacyBranchIdExpression(),
                $this->indexPredicateSql(),
            ));

            return;
        }

        DB::statement(sprintf(
            'CREATE INDEX IF NOT EXISTS %s ON ONLY photon_events ((%s), append_order DESC) INCLUDE (payload) WHERE %s',
            $this->quoteIdentifier(self::INDEX_NAME),
            $this->legacyBranchIdExpression(),
            $this->indexPredicateSql(),
        ));

        foreach ($this->photonEventPartitions() as $partition) {
            $indexName = $this->partitionIndexName($partition->table_name);
            $qualifiedTableName = $this->quoteQualifiedIdentifier($partition->schema_name, $partition->table_name);

            DB::statement(sprintf(
                'CREATE INDEX CONCURRENTLY IF NOT EXISTS %s ON %s ((%s), append_order DESC) INCLUDE (payload) WHERE %s',
                $this->quoteIdentifier($indexName),
                $qualifiedTableName,
                $this->legacyBranchIdExpression(),
                $this->indexPredicateSql(),
            ));

            if (! $this->partitionIndexAttached($partition->schema_name, $indexName)) {
                DB::statement(sprintf(
                    'ALTER INDEX %s ATTACH PARTITION %s',
                    $this->quoteIdentifier(self::INDEX_NAME),
                    $this->quoteQualifiedIdentifier($partition->schema_name, $indexName),
                ));
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        if (! $this->photonEventsIsPartitioned()) {
            DB::statement(sprintf(
                'DROP INDEX CONCURRENTLY IF EXISTS %s',
                $this->quoteIdentifier(self::INDEX_NAME),
            ));

            return;
        }

        DB::statement(sprintf('DROP INDEX IF EXISTS %s', $this->quoteIdentifier(self::INDEX_NAME)));

        foreach ($this->photonEventPartitions() as $partition) {
            DB::statement(sprintf(
                'DROP INDEX CONCURRENTLY IF EXISTS %s',
                $this->quoteQualifiedIdentifier($partition->schema_name, $this->partitionIndexName($partition->table_name)),
            ));
        }
    }

    private function photonEventsIsPartitioned(): bool
    {
        $row = DB::selectOne(<<<'SQL'
            SELECT CASE WHEN relkind = 'p' THEN 1 ELSE 0 END AS is_partitioned
            FROM pg_class
            WHERE oid = 'photon_events'::regclass
            SQL);

        return $row !== null && (int) ($row->is_partitioned ?? 0) === 1;
    }

    /**
     * @return list<object{schema_name: string, table_name: string}>
     */
    private function photonEventPartitions(): array
    {
        return DB::select(<<<'SQL'
            SELECT child_namespace.nspname AS schema_name, child.relname AS table_name
            FROM pg_inherits
            INNER JOIN pg_class parent ON parent.oid = pg_inherits.inhparent
            INNER JOIN pg_class child ON child.oid = pg_inherits.inhrelid
            INNER JOIN pg_namespace child_namespace ON child_namespace.oid = child.relnamespace
            WHERE parent.oid = 'photon_events'::regclass
            ORDER BY child_namespace.nspname, child.relname
            SQL);
    }

    private function partitionIndexAttached(string $schemaName, string $indexName): bool
    {
        $row = DB::selectOne(<<<'SQL'
            SELECT 1
            FROM pg_inherits
            WHERE inhparent = to_regclass(?)
              AND inhrelid = to_regclass(?)
            SQL, [self::INDEX_NAME, $schemaName.'.'.$indexName]);

        return $row !== null;
    }

    private function partitionIndexName(string $partitionTableName): string
    {
        return $partitionTableName.'_profile_imported_branch_latest_idx';
    }

    private function legacyBranchIdExpression(): string
    {
        return "jsonb_extract_path_text(payload, 'legacyBranchId')";
    }

    private function indexPredicateSql(): string
    {
        return sprintf(
            "aggregate_type = '%s' AND event_type = '%s'",
            $this->quoteLiteral(ProfileAggregate::TYPE),
            $this->quoteLiteral(ProfileBranchImported::class),
        );
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    private function quoteQualifiedIdentifier(string $schemaName, string $identifier): string
    {
        return $this->quoteIdentifier($schemaName).'.'.$this->quoteIdentifier($identifier);
    }

    private function quoteLiteral(string $value): string
    {
        return str_replace("'", "''", $value);
    }
};
