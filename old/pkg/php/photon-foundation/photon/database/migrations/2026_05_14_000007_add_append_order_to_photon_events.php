<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('photon_events', function (Blueprint $table): void {
            $table->unsignedBigInteger('append_order')->nullable()->after('event_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE SEQUENCE IF NOT EXISTS photon_events_append_order_seq');
            DB::statement("ALTER TABLE photon_events ALTER COLUMN append_order SET DEFAULT nextval('photon_events_append_order_seq')");
            DB::statement(<<<'SQL'
                WITH ordered AS (
                    SELECT event_id, ROW_NUMBER() OVER (ORDER BY recorded_at, event_id) AS append_order
                    FROM photon_events
                )
                UPDATE photon_events
                SET append_order = ordered.append_order
                FROM ordered
                WHERE photon_events.event_id = ordered.event_id
                  AND photon_events.append_order IS NULL
                SQL);
            DB::statement(<<<'SQL'
                SELECT setval(
                    'photon_events_append_order_seq',
                    GREATEST(COALESCE((SELECT MAX(append_order) FROM photon_events), 1), 1),
                    EXISTS(SELECT 1 FROM photon_events)
                )
                SQL);
            DB::statement('ALTER TABLE photon_events ALTER COLUMN append_order SET NOT NULL');
            DB::statement(
                'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS photon_events_append_order_unique '
                .'ON photon_events (append_order)'
            );
            DB::statement(
                'CREATE INDEX CONCURRENTLY IF NOT EXISTS photon_events_operation_append_idx '
                .'ON photon_events (operation_id, append_order)'
            );

            return;
        }

        DB::statement(<<<'SQL'
            WITH ordered AS (
                SELECT event_id, ROW_NUMBER() OVER (ORDER BY recorded_at, event_id) AS append_order
                FROM photon_events
            )
            UPDATE photon_events
            SET append_order = (
                SELECT ordered.append_order
                FROM ordered
                WHERE ordered.event_id = photon_events.event_id
            )
            WHERE append_order IS NULL
            SQL);

        Schema::table('photon_events', function (Blueprint $table): void {
            $table->unique('append_order', 'photon_events_append_order_unique');
            $table->index(['operation_id', 'append_order'], 'photon_events_operation_append_idx');
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS photon_events_operation_append_idx');
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS photon_events_append_order_unique');
            DB::statement("ALTER TABLE photon_events ALTER COLUMN append_order DROP DEFAULT");

            Schema::table('photon_events', function (Blueprint $table): void {
                $table->dropColumn('append_order');
            });
            DB::statement('DROP SEQUENCE IF EXISTS photon_events_append_order_seq');

            return;
        }

        Schema::table('photon_events', function (Blueprint $table): void {
            $table->dropIndex('photon_events_operation_append_idx');
            $table->dropUnique('photon_events_append_order_unique');
            $table->dropColumn('append_order');
        });
    }
};
