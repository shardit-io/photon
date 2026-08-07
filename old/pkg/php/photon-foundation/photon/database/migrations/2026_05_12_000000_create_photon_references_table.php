<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\References\BindingKind;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_references', function (Blueprint $table): void {
            $table->uuid('reference_id')->primary();
            $table->string('source_aggregate_type');
            $table->uuid('source_aggregate_id');
            $table->string('target_aggregate_type')->nullable();
            $table->uuid('target_aggregate_id')->nullable();
            $table->enum('binding_kind', array_map(
                static fn (BindingKind $kind): string => $kind->value,
                BindingKind::cases(),
            ));
            $table->integer('pinned_aggregate_version')->nullable();
            $table->timestamp('pinned_time', 6)->nullable();
            $table->jsonb('metadata');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index(
                ['source_aggregate_type', 'source_aggregate_id'],
                'photon_references_source_idx',
            );
            $table->index(
                ['target_aggregate_type', 'target_aggregate_id'],
                'photon_references_target_idx',
            );
            $table->index('binding_kind', 'photon_references_binding_kind_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_references');
    }
};
