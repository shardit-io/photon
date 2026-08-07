<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_aggregate_versions', function (Blueprint $table): void {
            $table->uuid('release_id');
            $table->string('aggregate_type');
            $table->uuid('aggregate_id');
            $table->unsignedBigInteger('version');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->primary(
                ['release_id', 'aggregate_type', 'aggregate_id'],
                'release_aggregate_versions_primary',
            );

            $table->foreign('release_id')
                ->references('id')
                ->on('releases')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_aggregate_versions');
    }
};
