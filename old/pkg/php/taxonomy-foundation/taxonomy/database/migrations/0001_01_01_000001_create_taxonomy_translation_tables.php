<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxonomy_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('taxonomy_id')
                ->constrained('taxonomies')
                ->cascadeOnDelete();
            $table->string('locale', 8)->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy_id', 'locale']);
        });

        Schema::create('taxonomy_term_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('taxonomy_term_id')
                ->constrained('taxonomy_terms')
                ->cascadeOnDelete();
            $table->string('locale', 8)->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy_term_id', 'locale']);
        });

        $defaultLocale = (string) config('app.locale', 'en');

        if (Schema::hasColumns('taxonomies', ['name', 'description'])) {
            DB::table('taxonomies')
                ->orderBy('id')
                ->get(['id', 'name', 'description', 'created_at', 'updated_at'])
                ->each(function (object $taxonomy) use ($defaultLocale): void {
                    DB::table('taxonomy_translations')->insert([
                        'taxonomy_id' => $taxonomy->id,
                        'locale' => $defaultLocale,
                        'name' => $taxonomy->name,
                        'description' => $taxonomy->description,
                        'created_at' => $taxonomy->created_at,
                        'updated_at' => $taxonomy->updated_at,
                    ]);
                });

            Schema::table('taxonomies', function (Blueprint $table): void {
                $table->dropColumn([
                    'name',
                    'description',
                ]);
            });
        }

        if (Schema::hasColumns('taxonomy_terms', ['name', 'description'])) {
            DB::table('taxonomy_terms')
                ->orderBy('id')
                ->get(['id', 'name', 'description', 'created_at', 'updated_at'])
                ->each(function (object $term) use ($defaultLocale): void {
                    DB::table('taxonomy_term_translations')->insert([
                        'taxonomy_term_id' => $term->id,
                        'locale' => $defaultLocale,
                        'name' => $term->name,
                        'description' => $term->description,
                        'created_at' => $term->created_at,
                        'updated_at' => $term->updated_at,
                    ]);
                });

            Schema::table('taxonomy_terms', function (Blueprint $table): void {
                $table->dropColumn([
                    'name',
                    'description',
                ]);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('taxonomies') && ! Schema::hasColumn('taxonomies', 'name')) {
            Schema::table('taxonomies', function (Blueprint $table): void {
                $table->string('name');
                $table->text('description')->nullable();
            });
        }

        if (Schema::hasTable('taxonomy_terms') && ! Schema::hasColumn('taxonomy_terms', 'name')) {
            Schema::table('taxonomy_terms', function (Blueprint $table): void {
                $table->string('name');
                $table->text('description')->nullable();
            });
        }

        Schema::dropIfExists('taxonomy_term_translations');
        Schema::dropIfExists('taxonomy_translations');
    }
};
