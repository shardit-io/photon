<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('aggregate_type');
            $table->uuid('aggregate_id');
            $table->integer('aggregate_version');
            $table->string('event_type');
            $table->integer('schema_version');
            $table->jsonb('payload');
            $table->jsonb('metadata');
            $table->uuid('parent_event_id')->nullable();
            $table->uuid('release_id')->nullable();
            $table->uuid('operation_id')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('effective_at', 6);
            $table->timestamp('recorded_at', 6);
            // True for events that bump the aggregate's version counter; false
            // for events implementing DoesNotIncrementAggregateVersion (corrections,
            // internal/system events, CRDT body patches) that legitimately reuse
            // the body's last version. Drives the partial UNIQUE index below
            // so the immutable-log invariant is enforced at the schema level
            // for regular events without breaking correction semantics.
            $table->boolean('bumps_aggregate_version');

            $table->index(
                ['aggregate_type', 'aggregate_id', 'aggregate_version'],
                'photon_events_aggregate_lookup_idx',
            );
            $table->index('release_id', 'photon_events_release_idx');
            $table->index('operation_id', 'photon_events_operation_idx');
            $table->index('correlation_id', 'photon_events_correlation_idx');
            $table->index('recorded_at', 'photon_events_recorded_at_idx');
        });

        DB::statement(
            'CREATE UNIQUE INDEX photon_events_aggregate_version_unique '
            .'ON photon_events (aggregate_type, aggregate_id, aggregate_version) '
            .'WHERE bumps_aggregate_version'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_events');
    }
};
