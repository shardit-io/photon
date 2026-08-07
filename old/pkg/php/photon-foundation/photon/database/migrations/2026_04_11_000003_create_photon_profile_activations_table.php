<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_activations', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->foreignUuid('profile_id')
                ->constrained('photon_profiles')
                ->cascadeOnDelete();
            $table->string('branch_name')->default('main');
            $table->uuid('revision_id')->nullable();
            $table->json('actor')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_activations');
    }
};

