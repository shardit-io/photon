<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aggregate_snapshots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->integer('at_aggregate_version');
            $table->jsonb('payload');
            $table->integer('schema_version');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('invalidated_at')->nullable();

            $table->unique(
                ['aggregate_type', 'aggregate_id', 'at_aggregate_version'],
                'aggregate_snapshots_version_unique',
            );
            $table->index(
                ['aggregate_type', 'aggregate_id'],
                'aggregate_snapshots_aggregate_idx',
            );
        });

        // Hot-path lookup: latest valid snapshot per aggregate.
        DB::statement(
            'CREATE INDEX aggregate_snapshots_latest_valid_idx '
            .'ON aggregate_snapshots (aggregate_type, aggregate_id, at_aggregate_version DESC) '
            .'WHERE invalidated_at IS NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregate_snapshots');
    }
};
