<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::create('photon_event_write_guards', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->unsignedBigInteger('append_order')->unique();
            $table->boolean('bumps_aggregate_version');
            $table->string('guard_aggregate_type')->nullable();
            $table->uuid('guard_aggregate_id')->nullable();
            $table->integer('guard_aggregate_version')->nullable();
            $table->timestamps();
            $table->unique(
                ['guard_aggregate_type', 'guard_aggregate_id', 'guard_aggregate_version'],
                'photon_event_write_guards_aggregate_unique',
            );
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE photon_event_write_guards
                ADD CONSTRAINT photon_event_write_guards_guard_triplet_check
                CHECK (
                    (
                        bumps_aggregate_version = true
                        AND guard_aggregate_type IS NOT NULL
                        AND guard_aggregate_id IS NOT NULL
                        AND guard_aggregate_version IS NOT NULL
                    )
                    OR (
                        bumps_aggregate_version = false
                        AND guard_aggregate_type IS NULL
                        AND guard_aggregate_id IS NULL
                        AND guard_aggregate_version IS NULL
                    )
                )
            SQL);
        }

        Schema::create('photon_event_partitions', function (Blueprint $table): void {
            $table->string('partition_key')->primary();
            $table->timestamp('month_starts_at', 6);
            $table->timestamp('month_ends_at', 6);
            $table->string('state');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedBigInteger('min_append_order')->nullable();
            $table->unsignedBigInteger('max_append_order')->nullable();
            $table->string('archive_path')->nullable();
            $table->string('archive_checksum')->nullable();
            $table->json('search_index')->nullable();
            $table->timestamp('verified_at', 6)->nullable();
            $table->timestamp('archived_at', 6)->nullable();
            $table->timestamp('purged_at', 6)->nullable();
            $table->text('alarm_reason')->nullable();
            $table->timestamp('health_checked_at', 6)->nullable();
            $table->timestamps();
        });

        DB::table('photon_event_write_guards')->insertUsing(
            ['event_id', 'append_order', 'bumps_aggregate_version', 'guard_aggregate_type', 'guard_aggregate_id', 'guard_aggregate_version', 'created_at', 'updated_at'],
            DB::table('photon_events')->selectRaw(
                "event_id, append_order, bumps_aggregate_version, CASE WHEN bumps_aggregate_version THEN aggregate_type ELSE NULL END, CASE WHEN bumps_aggregate_version THEN aggregate_id ELSE NULL END, CASE WHEN bumps_aggregate_version THEN aggregate_version ELSE NULL END, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP",
            ),
        );

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE photon_events RENAME TO photon_events_unpartitioned_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_aggregate_lookup_idx RENAME TO photon_events_aggregate_lookup_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_release_idx RENAME TO photon_events_release_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_operation_idx RENAME TO photon_events_operation_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_correlation_idx RENAME TO photon_events_correlation_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_recorded_at_idx RENAME TO photon_events_recorded_at_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_aggregate_version_unique RENAME TO photon_events_aggregate_version_unique_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_append_order_unique RENAME TO photon_events_append_order_unique_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_operation_append_idx RENAME TO photon_events_operation_append_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_publication_history_idx RENAME TO photon_events_publication_history_idx_legacy');
            DB::statement('ALTER INDEX IF EXISTS photon_events_publication_release_history_idx RENAME TO photon_events_publication_release_history_idx_legacy');

            DB::statement(<<<'SQL'
                CREATE TABLE photon_events (
                    event_id uuid NOT NULL,
                    append_order bigint NOT NULL DEFAULT nextval('photon_events_append_order_seq'),
                    aggregate_type varchar(255) NOT NULL,
                    aggregate_id uuid NOT NULL,
                    aggregate_version integer NOT NULL,
                    event_type varchar(255) NOT NULL,
                    schema_version integer NOT NULL,
                    payload jsonb NOT NULL,
                    metadata jsonb NOT NULL,
                    parent_event_id uuid NULL,
                    release_id uuid NULL,
                    operation_id uuid NULL,
                    correlation_id uuid NULL,
                    effective_at timestamp(6) without time zone NOT NULL,
                    recorded_at timestamp(6) without time zone NOT NULL,
                    bumps_aggregate_version boolean NOT NULL
                ) PARTITION BY RANGE (recorded_at)
            SQL);

            DB::statement('CREATE INDEX photon_events_aggregate_lookup_idx ON photon_events (aggregate_type, aggregate_id, aggregate_version)');
            DB::statement('CREATE INDEX photon_events_release_idx ON photon_events (release_id)');
            DB::statement('CREATE INDEX photon_events_operation_idx ON photon_events (operation_id)');
            DB::statement('CREATE INDEX photon_events_correlation_idx ON photon_events (correlation_id)');
            DB::statement('CREATE INDEX photon_events_recorded_at_idx ON photon_events (recorded_at)');
            DB::statement('CREATE INDEX photon_events_append_order_unique ON photon_events (append_order)');
            DB::statement('CREATE INDEX photon_events_operation_append_idx ON photon_events (operation_id, append_order)');
            DB::statement('CREATE INDEX photon_events_publication_history_idx ON photon_events (aggregate_type, aggregate_id, aggregate_version DESC, recorded_at DESC, event_id DESC)');
            DB::statement('CREATE INDEX photon_events_publication_release_history_idx ON photon_events (release_id, aggregate_type, aggregate_id, aggregate_version DESC, recorded_at DESC, event_id DESC)');

            $bounds = DB::selectOne(<<<'SQL'
                SELECT
                    date_trunc('month', LEAST(COALESCE(MIN(recorded_at), CURRENT_TIMESTAMP), CAST('2026-04-01 00:00:00' AS TIMESTAMP))) AS min_month,
                    date_trunc('month', GREATEST(COALESCE(MAX(recorded_at), CURRENT_TIMESTAMP), CURRENT_TIMESTAMP + INTERVAL '1 month')) AS max_month
                FROM photon_events_unpartitioned_legacy
            SQL);

            $cursor = new DateTimeImmutable((string) $bounds->min_month.' UTC');
            $max = new DateTimeImmutable((string) $bounds->max_month.' UTC');

            while ($cursor <= $max) {
                $from = $cursor->format('Y-m-01 00:00:00');
                $to = $cursor->modify('first day of next month')->format('Y-m-01 00:00:00');
                $table = sprintf('photon_events_%s', $cursor->format('Y_m'));

                DB::statement(sprintf(
                    "CREATE TABLE IF NOT EXISTS %s PARTITION OF photon_events FOR VALUES FROM ('%s') TO ('%s')",
                    $table,
                    $from,
                    $to,
                ));

                $cursor = $cursor->modify('first day of next month');
            }

            DB::statement(<<<'SQL'
                INSERT INTO photon_events (
                    event_id,
                    append_order,
                    aggregate_type,
                    aggregate_id,
                    aggregate_version,
                    event_type,
                    schema_version,
                    payload,
                    metadata,
                    parent_event_id,
                    release_id,
                    operation_id,
                    correlation_id,
                    effective_at,
                    recorded_at,
                    bumps_aggregate_version
                )
                SELECT
                    event_id,
                    append_order,
                    aggregate_type,
                    aggregate_id,
                    aggregate_version,
                    event_type,
                    schema_version,
                    payload,
                    metadata,
                    parent_event_id,
                    release_id,
                    operation_id,
                    correlation_id,
                    effective_at,
                    recorded_at,
                    bumps_aggregate_version
                FROM photon_events_unpartitioned_legacy
                ORDER BY append_order
            SQL);

            DB::statement('DROP TABLE photon_events_unpartitioned_legacy CASCADE');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE TABLE photon_events_flat_restore (
                    event_id uuid PRIMARY KEY,
                    append_order bigint NOT NULL DEFAULT nextval('photon_events_append_order_seq'),
                    aggregate_type varchar(255) NOT NULL,
                    aggregate_id uuid NOT NULL,
                    aggregate_version integer NOT NULL,
                    event_type varchar(255) NOT NULL,
                    schema_version integer NOT NULL,
                    payload jsonb NOT NULL,
                    metadata jsonb NOT NULL,
                    parent_event_id uuid NULL,
                    release_id uuid NULL,
                    operation_id uuid NULL,
                    correlation_id uuid NULL,
                    effective_at timestamp(6) without time zone NOT NULL,
                    recorded_at timestamp(6) without time zone NOT NULL,
                    bumps_aggregate_version boolean NOT NULL
                )
            SQL);

            DB::statement(<<<'SQL'
                INSERT INTO photon_events_flat_restore (
                    event_id,
                    append_order,
                    aggregate_type,
                    aggregate_id,
                    aggregate_version,
                    event_type,
                    schema_version,
                    payload,
                    metadata,
                    parent_event_id,
                    release_id,
                    operation_id,
                    correlation_id,
                    effective_at,
                    recorded_at,
                    bumps_aggregate_version
                )
                SELECT
                    event_id,
                    append_order,
                    aggregate_type,
                    aggregate_id,
                    aggregate_version,
                    event_type,
                    schema_version,
                    payload,
                    metadata,
                    parent_event_id,
                    release_id,
                    operation_id,
                    correlation_id,
                    effective_at,
                    recorded_at,
                    bumps_aggregate_version
                FROM photon_events
                ORDER BY append_order
            SQL);

            DB::statement('DROP TABLE photon_events CASCADE');
            DB::statement('ALTER TABLE photon_events_flat_restore RENAME TO photon_events');
            DB::statement('CREATE INDEX photon_events_aggregate_lookup_idx ON photon_events (aggregate_type, aggregate_id, aggregate_version)');
            DB::statement('CREATE INDEX photon_events_release_idx ON photon_events (release_id)');
            DB::statement('CREATE INDEX photon_events_operation_idx ON photon_events (operation_id)');
            DB::statement('CREATE INDEX photon_events_correlation_idx ON photon_events (correlation_id)');
            DB::statement('CREATE INDEX photon_events_recorded_at_idx ON photon_events (recorded_at)');
            DB::statement('CREATE UNIQUE INDEX photon_events_aggregate_version_unique ON photon_events (aggregate_type, aggregate_id, aggregate_version) WHERE bumps_aggregate_version');
            DB::statement('CREATE UNIQUE INDEX photon_events_append_order_unique ON photon_events (append_order)');
            DB::statement('CREATE INDEX photon_events_operation_append_idx ON photon_events (operation_id, append_order)');
        }

        Schema::dropIfExists('photon_event_partitions');
        Schema::dropIfExists('photon_event_write_guards');
    }
};
