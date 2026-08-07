<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_listing_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('party_listing_id')
                ->constrained('party_listings')
                ->cascadeOnDelete();
            $table->string('locale', 8)->index();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['party_listing_id', 'locale']);
        });

        if (Schema::hasColumns('party_listings', ['display_name', 'description'])) {
            $defaultLocale = (string) config('app.locale', 'en');

            DB::table('party_listings')
                ->orderBy('id')
                ->get(['id', 'display_name', 'description', 'created_at', 'updated_at'])
                ->each(function (object $listing) use ($defaultLocale): void {
                    DB::table('party_listing_translations')->insert([
                        'party_listing_id' => $listing->id,
                        'locale' => $defaultLocale,
                        'display_name' => $listing->display_name,
                        'description' => $listing->description,
                        'created_at' => $listing->created_at,
                        'updated_at' => $listing->updated_at,
                    ]);
                });

            Schema::table('party_listings', function (Blueprint $table): void {
                $table->dropColumn([
                    'display_name',
                    'description',
                ]);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('party_listings') && ! Schema::hasColumn('party_listings', 'display_name')) {
            Schema::table('party_listings', function (Blueprint $table): void {
                $table->string('display_name');
                $table->text('description')->nullable();
            });
        }

        Schema::dropIfExists('party_listing_translations');
    }
};
