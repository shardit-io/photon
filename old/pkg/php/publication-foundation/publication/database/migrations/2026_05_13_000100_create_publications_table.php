<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_entity_scopes', function (Blueprint $table): void {
            $table->uuid('publication_id')->primary();
            $table->string('entity_code')->index();
            $table->timestamps();
        });

        Schema::create('publications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('entity_code');
            $table->string('slug');
            $table->string('title')->nullable();
            $table->json('content')->nullable();
            $table->json('current_payload')->nullable();
            $table->json('draft_payload')->nullable();
            $table->unsignedBigInteger('current_aggregate_version')->default(0);
            $table->unsignedBigInteger('draft_aggregate_version')->nullable();
            $table->uuid('draft_base_event_id')->nullable();
            $table->timestamp('draft_stale_since')->nullable();
            $table->unsignedInteger('schema_version')->default(1);
            $table->json('meta')->nullable();
            $table->string('status')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['entity_code', 'slug']);
            $table->index(['entity_code', 'status']);
            $table->foreign('draft_base_event_id')
                ->references('event_id')
                ->on('photon_events');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
        Schema::dropIfExists('publication_entity_scopes');
    }
};
