<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE INDEX CONCURRENTLY IF NOT EXISTS photon_events_publication_release_history_idx '
                .'ON photon_events (release_id, aggregate_type, aggregate_id, aggregate_version DESC, recorded_at DESC, event_id DESC)'
            );

            return;
        }

        DB::statement(
            'CREATE INDEX IF NOT EXISTS photon_events_publication_release_history_idx '
            .'ON photon_events (release_id, aggregate_type, aggregate_id, aggregate_version DESC, recorded_at DESC, event_id DESC)'
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS photon_events_publication_release_history_idx');

            return;
        }

        DB::statement('DROP INDEX IF EXISTS photon_events_publication_release_history_idx');
    }
};
