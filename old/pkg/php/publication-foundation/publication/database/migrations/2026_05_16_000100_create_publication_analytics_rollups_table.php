<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_analytics_rollups', function (Blueprint $table): void {
            $table->string('scope')->primary();
            $table->unsignedInteger('draft_count')->default(0);
            $table->unsignedInteger('published_count')->default(0);
            $table->unsignedInteger('archived_count')->default(0);
            $table->uuid('last_event_id')->nullable();
            $table->unsignedBigInteger('last_processed_append_order')->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_analytics_rollups');
    }
};
