<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Disable transactions to allow concurrent index creation on PostgreSQL.
     */
    public $withinTransaction = false;

    /**
     * Run the migrations.
     * Modifies the photon_profiles table to store parent-child relationship (parent_profile_id).
     * Physical database-level foreign key constraints are intentionally omitted to prevent ordering 
     * violations and failures during event-sourced projection replays.
     */
    public function up(): void
    {
        if (Schema::hasTable('photon_profiles')) {
            Schema::table('photon_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('photon_profiles', 'parent_profile_id')) {
                    $table->uuid('parent_profile_id')->nullable();
                }
            });

            $indexExists = Schema::hasIndex('photon_profiles', 'photon_profiles_parent_profile_id_index');

            if (!$indexExists) {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS photon_profiles_parent_profile_id_index ON photon_profiles (parent_profile_id)');
                } else {
                    Schema::table('photon_profiles', function (Blueprint $table) {
                        $table->index('parent_profile_id', 'photon_profiles_parent_profile_id_index');
                    });
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('photon_profiles')) {
            $indexExists = Schema::hasIndex('photon_profiles', 'photon_profiles_parent_profile_id_index');

            if ($indexExists) {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('DROP INDEX CONCURRENTLY IF EXISTS photon_profiles_parent_profile_id_index');
                } else {
                    Schema::table('photon_profiles', function (Blueprint $table) {
                        $table->dropIndex('photon_profiles_parent_profile_id_index');
                    });
                }
            }

            Schema::table('photon_profiles', function (Blueprint $table) {
                if (Schema::hasColumn('photon_profiles', 'parent_profile_id')) {
                    $table->dropColumn('parent_profile_id');
                }
            });
        }
    }
};
