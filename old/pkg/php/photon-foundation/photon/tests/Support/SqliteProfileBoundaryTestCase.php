<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

abstract class SqliteProfileBoundaryTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        // This contract test exercises WebsiteProfileManager read behavior and
        // the query shape of the non-PG imported-main fallback only.
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('photon_events')) {
            Schema::create('photon_events', function (Blueprint $table): void {
                $table->uuid('event_id')->primary();
                $table->unsignedBigInteger('append_order')->unique();
                $table->string('aggregate_type');
                $table->uuid('aggregate_id');
                $table->integer('aggregate_version');
                $table->string('event_type');
                $table->integer('schema_version');
                $table->json('payload');
                $table->json('metadata');
                $table->uuid('parent_event_id')->nullable();
                $table->uuid('release_id')->nullable();
                $table->uuid('operation_id')->nullable();
                $table->uuid('correlation_id')->nullable();
                $table->timestamp('effective_at', 6);
                $table->timestamp('recorded_at', 6);
                $table->boolean('bumps_aggregate_version');
                $table->index(['aggregate_type', 'aggregate_id', 'event_type'], 'photon_events_profile_branch_lookup_idx');
            });
        }

        if (! Schema::hasTable('photon_profiles')) {
            Schema::create('photon_profiles', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('key')->nullable();
                $table->string('name');
                $table->string('status')->default('draft');
                $table->string('active_branch')->default('main');
                $table->boolean('main_branch_locked')->default(false);
                $table->json('source')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('photon_profile_revisions')) {
            Schema::create('photon_profile_revisions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('profile_id');
                $table->string('branch_name')->default('main');
                $table->json('parents')->nullable();
                $table->string('message')->nullable();
                $table->json('actor')->nullable();
                $table->json('change_summary')->nullable();
                $table->string('tree_hash')->nullable();
                $table->json('tree');
                $table->timestamps();
                $table->index(['profile_id', 'branch_name'], 'photon_profile_revisions_profile_branch_idx');
            });
        }

        if (! Schema::hasTable('photon_profile_branches')) {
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
                $table->unique(['profile_id', 'name'], 'photon_profile_branches_profile_id_name_unique');
                $table->index('head_revision_id', 'photon_profile_branches_head_revision_id_index');
                $table->index('created_from_revision_id', 'photon_profile_branches_created_from_revision_id_index');
            });
        }

        if (! Schema::hasTable('photon_profile_views')) {
            Schema::create('photon_profile_views', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('key')->nullable();
                $table->string('name')->nullable();
                $table->string('status')->default('draft');
                $table->string('active_branch')->default('main');
                $table->boolean('main_branch_locked')->default(false);
                $table->json('source')->nullable();
                $table->json('meta')->nullable();
                $table->uuid('latest_revision_id')->nullable();
                $table->string('latest_branch_name')->nullable();
                $table->json('latest_tree')->nullable();
                $table->string('latest_tree_hash')->nullable();
                $table->timestamp('latest_recorded_at', 6)->nullable();
                $table->timestamp('latest_imported_at', 6)->nullable();
                $table->timestamps();
            });
        }
    }
}
