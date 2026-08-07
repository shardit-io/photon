<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_outbox', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('projector');
            $table->uuid('event_id');
            $table->unsignedBigInteger('append_order');
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->unsignedInteger('aggregate_version');
            $table->string('event_type');
            $table->timestampTz('recorded_at');
            $table->timestampTz('available_at')->nullable();
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('lock_expires_at')->nullable();
            $table->uuid('claim_token')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampsTz();

            $table->unique(['projector', 'event_id'], 'event_outbox_projector_event_unique');
            $table->index('append_order', 'event_outbox_append_order_idx');
            $table->index(
                ['processed_at', 'available_at', 'lock_expires_at', 'append_order'],
                'event_outbox_claim_idx',
            );
            $table->index(['projector', 'processed_at'], 'event_outbox_projector_processed_idx');
        });

        DB::statement(
            'CREATE INDEX event_outbox_pending_projector_aggregate_append_idx '.
            'ON event_outbox (projector, aggregate_id, append_order) '.
            'WHERE processed_at IS NULL',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('event_outbox');
    }
};
