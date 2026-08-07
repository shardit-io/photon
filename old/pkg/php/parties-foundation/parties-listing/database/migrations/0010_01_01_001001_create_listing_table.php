<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('party_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->uuidMorphs('subject');

            $table->json('meta')->nullable();

            $table->string('status')->default('draft')->index();
            $table->string('type')->nullable()->index();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id'], 'party_listings_subject_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('party_listings');
    }
};
