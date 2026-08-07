<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_revision_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('profile_id')->index();
            $table->string('branch_name')->index();
            $table->jsonb('parents')->nullable();
            $table->string('message')->default('Profile update');
            $table->jsonb('actor')->nullable();
            $table->jsonb('change_summary')->nullable();
            $table->string('tree_hash', 64)->index();
            $table->jsonb('tree');
            $table->timestamp('recorded_at', 6);
            $table->timestamp('imported_at', 6);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index(
                ['profile_id', 'branch_name', 'recorded_at', 'id'],
                'photon_profile_revision_views_profile_branch_recorded_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_revision_views');
    }
};
