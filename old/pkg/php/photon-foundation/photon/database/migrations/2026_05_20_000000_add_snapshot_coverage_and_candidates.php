<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aggregate_snapshots', function (Blueprint $table): void {
            $table->unsignedBigInteger('covered_until_append_order')->nullable()->after('created_at');
            $table->timestamp('covered_until_recorded_at', 6)->nullable()->after('covered_until_append_order');
        });

        Schema::create('photon_snapshot_candidates', function (Blueprint $table): void {
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->unsignedBigInteger('last_append_order');
            $table->timestamp('queued_at', 6);

            $table->primary(
                ['aggregate_type', 'aggregate_id'],
                'photon_snapshot_candidates_primary',
            );
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE INDEX IF NOT EXISTS aggregate_snapshots_invalidated_prune_idx '
                .'ON aggregate_snapshots (invalidated_at, id) '
                .'WHERE invalidated_at IS NOT NULL'
            );
            DB::statement(
                'CREATE INDEX IF NOT EXISTS photon_snapshot_candidates_take_idx '
                .'ON photon_snapshot_candidates (aggregate_type, last_append_order, aggregate_id)'
            );

            return;
        }

        Schema::table('aggregate_snapshots', function (Blueprint $table): void {
            $table->index(
                ['invalidated_at', 'id'],
                'aggregate_snapshots_invalidated_prune_idx',
            );
        });
        Schema::table('photon_snapshot_candidates', function (Blueprint $table): void {
            $table->index(
                ['aggregate_type', 'last_append_order', 'aggregate_id'],
                'photon_snapshot_candidates_take_idx',
            );
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS photon_snapshot_candidates_take_idx');
            DB::statement('DROP INDEX IF EXISTS aggregate_snapshots_invalidated_prune_idx');
        } else {
            Schema::table('photon_snapshot_candidates', function (Blueprint $table): void {
                $table->dropIndex('photon_snapshot_candidates_take_idx');
            });
            Schema::table('aggregate_snapshots', function (Blueprint $table): void {
                $table->dropIndex('aggregate_snapshots_invalidated_prune_idx');
            });
        }

        Schema::dropIfExists('photon_snapshot_candidates');

        Schema::table('aggregate_snapshots', function (Blueprint $table): void {
            $table->dropColumn([
                'covered_until_append_order',
                'covered_until_recorded_at',
            ]);
        });
    }
};
