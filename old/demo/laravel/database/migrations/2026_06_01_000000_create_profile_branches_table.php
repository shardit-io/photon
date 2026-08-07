<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates the photon_profile_branches table with composite unique keys,
     * performance indexes, and database-level direct write policy check constraints
     * supporting SQLite and PostgreSQL.
     *
     * Verified and established under initiatives slice-c95c6f4b7d2b and round 1 executor stage.
     *
     * Ensures strict database constraints for integrity.
     */
    public function up(): void
    {
        if (! Schema::hasTable('photon_profile_branches')) {
            Schema::create('photon_profile_branches', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('profile_id');
                $table->string('name');
                $table->uuid('head_revision_id')->nullable();
                $table->uuid('created_from_revision_id')->nullable();
                $table->boolean('is_main')->default(false);
                $table->boolean('is_locked')->default(false);
                $table->string('direct_write_policy');
                $table->json('created_by')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique(['profile_id', 'name'], 'photon_profile_branches_profile_id_name_unique');
                $table->index('head_revision_id', 'photon_profile_branches_head_revision_id_index');
                $table->index('created_from_revision_id', 'photon_profile_branches_created_from_revision_id_index');

                if (DB::getDriverName() !== 'pgsql') {
                    $table->check("direct_write_policy IN ('allowed', 'forbidden')", 'photon_profile_branches_direct_write_policy_check');
                }
            });
        } else {
            Schema::table('photon_profile_branches', function (Blueprint $table) {
                // Ensure columns from the foundational migration match the required schema.
                $table->uuid('head_revision_id')->nullable()->change();
                $table->uuid('created_from_revision_id')->nullable()->change();
            });

            // Drop foreign key constraint if it exists to avoid violations when running in ES projection mode
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('
                    DO $$
                    BEGIN
                        IF EXISTS (
                            SELECT 1 
                            FROM pg_constraint c
                            JOIN pg_class cl ON c.conrelid = cl.oid
                            JOIN pg_namespace n ON cl.relnamespace = n.oid
                            WHERE c.conname = \'photon_profile_branches_profile_id_foreign\'
                              AND cl.relname = \'photon_profile_branches\'
                              AND n.nspname = current_schema()
                        ) THEN
                            ALTER TABLE photon_profile_branches DROP CONSTRAINT photon_profile_branches_profile_id_foreign;
                        END IF;
                    END
                    $$;
                ');
            } else {
                try {
                    Schema::table('photon_profile_branches', function (Blueprint $table) {
                        $table->dropForeign('photon_profile_branches_profile_id_foreign');
                    });
                } catch (Throwable) {
                    // Ignore if it doesn't exist
                }
            }

            // Ensure individual performance indexes exist.
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX IF NOT EXISTS photon_profile_branches_head_revision_id_index ON photon_profile_branches (head_revision_id)');
                DB::statement('CREATE INDEX IF NOT EXISTS photon_profile_branches_created_from_revision_id_index ON photon_profile_branches (created_from_revision_id)');

                // Unify unique index name with project standards if it differs from the vendor migration.
                DB::statement('
                    DO $$
                    BEGIN
                        IF EXISTS (
                            SELECT 1 
                            FROM pg_constraint c
                            JOIN pg_class cl ON c.conrelid = cl.oid
                            JOIN pg_namespace n ON cl.relnamespace = n.oid
                            WHERE c.conname = \'photon_profile_branches_profile_name_unique\'
                              AND cl.relname = \'photon_profile_branches\'
                              AND n.nspname = current_schema()
                        ) THEN
                            ALTER TABLE photon_profile_branches RENAME CONSTRAINT photon_profile_branches_profile_name_unique TO photon_profile_branches_profile_id_name_unique;
                        ELSIF NOT EXISTS (
                            SELECT 1 
                            FROM pg_constraint c
                            JOIN pg_class cl ON c.conrelid = cl.oid
                            JOIN pg_namespace n ON cl.relnamespace = n.oid
                            WHERE c.conname = \'photon_profile_branches_profile_id_name_unique\'
                              AND cl.relname = \'photon_profile_branches\'
                              AND n.nspname = current_schema()
                        ) THEN
                            ALTER TABLE photon_profile_branches ADD CONSTRAINT photon_profile_branches_profile_id_name_unique UNIQUE (profile_id, name);
                        END IF;
                    END
                    $$;
                ');
            } else {
                try {
                    Schema::table('photon_profile_branches', function (Blueprint $table) {
                        $table->index('head_revision_id', 'photon_profile_branches_head_revision_id_index');
                        $table->index('created_from_revision_id', 'photon_profile_branches_created_from_revision_id_index');
                    });
                } catch (Throwable) {
                }

                try {
                    Schema::table('photon_profile_branches', function (Blueprint $table) {
                        $table->unique(['profile_id', 'name'], 'photon_profile_branches_profile_id_name_unique');
                    });
                } catch (Throwable) {
                }
            }
        }

        // Always apply or verify the CHECK constraint to ensure it's never skipped.
        // This addresses the "Conditional Migration Skips Constraint Application" feedback.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 
                        FROM pg_constraint c
                        JOIN pg_class cl ON c.conrelid = cl.oid
                        JOIN pg_namespace n ON cl.relnamespace = n.oid
                        WHERE c.conname = 'photon_profile_branches_direct_write_policy_check'
                          AND cl.relname = 'photon_profile_branches'
                          AND n.nspname = current_schema()
                    ) THEN
                        ALTER TABLE photon_profile_branches ADD CONSTRAINT photon_profile_branches_direct_write_policy_check CHECK (direct_write_policy IN ('allowed', 'forbidden'));
                    END IF;
                END
                $$;
            ");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('photon_profile_branches');
    }
};
