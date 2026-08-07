<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_release_previews', function (Blueprint $table): void {
            $table->uuid('release_id');
            $table->uuid('profile_id');
            $table->string('branch_name');
            $table->string('branch_state');
            $table->uuid('legacy_branch_id')->index();
            $table->uuid('head_revision_id');
            $table->uuid('created_from_revision_id')->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('direct_write_policy')->default('allowed');
            $table->jsonb('created_by')->nullable();
            $table->jsonb('meta')->nullable();
            $table->jsonb('profile');
            $table->jsonb('release_payload');
            $table->unsignedInteger('release_aggregate_version')->default(0);
            $table->string('tree_hash', 64);
            $table->jsonb('tree');
            $table->timestamp('recorded_at', 6);
            $table->timestamp('imported_at', 6);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->primary(['release_id', 'profile_id'], 'photon_profile_release_previews_primary');
            $table->index(['profile_id', 'branch_state'], 'photon_profile_release_previews_profile_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_release_previews');
    }
};
