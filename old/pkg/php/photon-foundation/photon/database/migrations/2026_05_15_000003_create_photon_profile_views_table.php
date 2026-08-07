<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->nullable()->index();
            $table->string('name');
            $table->string('status')->default('draft')->index();
            $table->string('active_branch')->default('main');
            $table->boolean('main_branch_locked')->default(false);
            $table->jsonb('source')->nullable();
            $table->jsonb('meta')->nullable();
            $table->uuid('latest_revision_id')->nullable();
            $table->string('latest_branch_name')->nullable();
            $table->jsonb('latest_tree');
            $table->string('latest_tree_hash', 64);
            $table->timestamp('latest_recorded_at', 6)->nullable();
            $table->timestamp('latest_imported_at', 6)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index(['status', 'active_branch'], 'photon_profile_views_status_active_branch_idx');
            $table->index(['latest_recorded_at', 'id'], 'photon_profile_views_latest_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_views');
    }
};
