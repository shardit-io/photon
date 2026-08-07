<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(OperationalGuards::TABLE, function (Blueprint $table): void {
            $table->uuid('rebuild_operation_id')->primary();
            $table->string('projection_type');
            $table->string('source_target');
            $table->string('target');
            $table->string('phase');
            $table->unsignedBigInteger('source_head_append_order')->nullable();
            $table->timestamp('source_head_recorded_at', 6)->nullable();
            $table->unsignedBigInteger('applied_append_order')->nullable();
            $table->timestamp('applied_recorded_at', 6)->nullable();
            $table->unsignedInteger('latest_lag_ms')->nullable();
            $table->timestamp('lag_sampled_at', 6)->nullable();
            $table->unsignedInteger('consecutive_non_decreasing_count')->default(0);
            $table->string('lease_owner')->nullable();
            $table->timestamp('lease_expires_at', 6)->nullable();
            $table->uuid('swap_operation_id')->nullable();
            $table->text('alarm_reason')->nullable();
            $table->timestamp('created_at', 6);
            $table->timestamp('updated_at', 6);

            $table->index('projection_type', 'photon_rebuilds_projection_type_idx');
            $table->index('phase', 'photon_rebuilds_phase_idx');
            $table->index('lease_expires_at', 'photon_rebuilds_lease_expires_idx');
            $table->index('swap_operation_id', 'photon_rebuilds_swap_operation_idx');
        });

        Schema::create(OperationalGuards::LIVE_TARGETS_TABLE, function (Blueprint $table): void {
            $table->string('projection_type')->primary();
            $table->string('live_target');
            $table->timestamp('updated_at', 6);
        });

        Schema::create(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('projection_type');
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('snapshot_hash');
            $table->string('replay_hash');
            $table->json('details');
            $table->timestamp('checked_at', 6);

            $table->index(['projection_type', 'checked_at'], 'photon_rebuild_snapshot_mismatches_projection_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE);
        Schema::dropIfExists(OperationalGuards::LIVE_TARGETS_TABLE);
        Schema::dropIfExists(OperationalGuards::TABLE);
    }
};
