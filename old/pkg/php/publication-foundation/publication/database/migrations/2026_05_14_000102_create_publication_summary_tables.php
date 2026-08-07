<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_summaries', function (Blueprint $table): void {
            $table->uuid('publication_id')->primary();
            $table->string('entity_code');
            $table->string('slug');
            $table->string('status');
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('current_aggregate_version')->nullable();
            $table->unsignedBigInteger('draft_aggregate_version')->nullable();
            $table->unsignedBigInteger('membership_aggregate_version')->default(0);
            $table->timestamps();

            $table->foreign('publication_id')->references('id')->on('publications')->cascadeOnDelete();
            $table->index(['entity_code', 'status', 'published_at'], 'publication_summaries_entity_status_published_idx');
            $table->index(['slug', 'entity_code'], 'publication_summaries_slug_entity_idx');
        });

        Schema::create('publication_summary_terms', function (Blueprint $table): void {
            $table->id();
            $table->uuid('publication_id');
            $table->string('kind');
            $table->uuid('taxonomy_term_id');
            $table->timestamps();

            $table->foreign('publication_id')->references('publication_id')->on('publication_summaries')->cascadeOnDelete();
            $table->foreign('taxonomy_term_id')->references('id')->on('taxonomy_terms')->cascadeOnDelete();
            $table->unique(['publication_id', 'kind', 'taxonomy_term_id'], 'publication_summary_terms_unique');
            $table->index(['kind', 'taxonomy_term_id'], 'publication_summary_terms_kind_term_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_summary_terms');
        Schema::dropIfExists('publication_summaries');
    }
};
