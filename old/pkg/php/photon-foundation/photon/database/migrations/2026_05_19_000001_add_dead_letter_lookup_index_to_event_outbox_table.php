<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX event_outbox_dead_letter_projector_aggregate_append_idx '.
            'ON event_outbox (projector, aggregate_id, append_order) '.
            'WHERE dead_lettered_at IS NOT NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS event_outbox_dead_letter_projector_aggregate_append_idx');
    }
};
