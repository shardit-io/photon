<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_profile_revisions', function (Blueprint $table): void {
            $table->index(['created_at', 'id'], 'photon_profile_revisions_created_id_idx');
        });

        Schema::table('photon_profile_branches', function (Blueprint $table): void {
            $table->index(['created_at', 'id'], 'photon_profile_branches_created_id_idx');
        });

        Schema::table('photon_profile_audits', function (Blueprint $table): void {
            $table->index(['created_at', 'id'], 'photon_profile_audits_created_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('photon_profile_audits', function (Blueprint $table): void {
            $table->dropIndex('photon_profile_audits_created_id_idx');
        });

        Schema::table('photon_profile_branches', function (Blueprint $table): void {
            $table->dropIndex('photon_profile_branches_created_id_idx');
        });

        Schema::table('photon_profile_revisions', function (Blueprint $table): void {
            $table->dropIndex('photon_profile_revisions_created_id_idx');
        });
    }
};
