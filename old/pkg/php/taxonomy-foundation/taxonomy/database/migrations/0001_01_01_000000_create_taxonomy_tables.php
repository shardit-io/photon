<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Kalnoy\Nestedset\NestedSet;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('taxonomies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->timestamps();
        });

        Schema::create('taxonomy_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('taxonomy_id')->index()->references('id')->on('taxonomies')->cascadeOnDelete();

            $table->unsignedInteger(NestedSet::LFT)->default(0);
            $table->unsignedInteger(NestedSet::RGT)->default(0);
            $table->uuid('parent_id')->nullable()->index();

            $table->string('slug');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['taxonomy_id', 'parent_id', 'slug']);
            $table->index(['taxonomy_id', NestedSet::LFT, NestedSet::RGT]);
        });

        Schema::table('taxonomy_terms', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('taxonomy_terms')->nullOnDelete();
        });

        Schema::create('termables', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('taxonomy_term_id')
                ->constrained('taxonomy_terms')
                ->cascadeOnDelete();
            $table->uuidMorphs('termable');
            $table->timestamps();

            $table->unique(['taxonomy_term_id', 'termable_type', 'termable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('termables');
        Schema::dropIfExists('taxonomy_terms');
        Schema::dropIfExists('taxonomables');
    }
};
