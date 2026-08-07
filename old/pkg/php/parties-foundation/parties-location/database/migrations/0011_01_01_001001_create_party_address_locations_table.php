<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('party_address_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_address_id')
                ->unique()
                ->constrained('party_addresses')
                ->cascadeOnDelete();
            $table->foreignUuid('loc_id')
                ->constrained('locations')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->index('loc_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_address_locations');
    }
};
