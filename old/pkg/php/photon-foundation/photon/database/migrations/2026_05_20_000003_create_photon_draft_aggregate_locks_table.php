<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('photon_draft_aggregate_locks')) {
            return;
        }

        Schema::create('photon_draft_aggregate_locks', function (Blueprint $table): void {
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->primary(
                ['aggregate_type', 'aggregate_id'],
                'photon_draft_aggregate_locks_primary',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_draft_aggregate_locks');
    }
};
