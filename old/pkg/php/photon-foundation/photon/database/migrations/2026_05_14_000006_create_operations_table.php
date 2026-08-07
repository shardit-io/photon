<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\Operations\Reversibility;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind');
            $table->string('status');
            $table->timestamp('started_at', 6);
            $table->timestamp('completed_at', 6)->nullable();
            $table->jsonb('parameters');
            $table->uuid('parent_operation_id')->nullable();
            $table->enum('reversibility', array_map(
                static fn (Reversibility $reversibility): string => $reversibility->value,
                Reversibility::cases(),
            ));
            $table->text('actor');

            $table->index('status', 'operations_status_idx');
            $table->index('kind', 'operations_kind_idx');
            $table->index('reversibility', 'operations_reversibility_idx');
            $table->index('parent_operation_id', 'operations_parent_operation_idx');
            $table->index('started_at', 'operations_started_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations');
    }
};
