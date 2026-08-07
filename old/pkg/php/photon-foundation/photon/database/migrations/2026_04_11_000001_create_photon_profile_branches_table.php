<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_branches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('profile_id');
            $table->string('name');
            $table->uuid('head_revision_id')->nullable();
            $table->uuid('created_from_revision_id')->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('direct_write_policy')->default('allowed');
            $table->json('created_by')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['profile_id', 'name'], 'photon_profile_branches_profile_name_unique');
            $table->index(['profile_id', 'is_main'], 'photon_profile_branches_profile_main_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_branches');
    }
};
