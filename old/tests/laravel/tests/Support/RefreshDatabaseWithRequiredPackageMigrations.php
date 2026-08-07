<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Throwable;

trait RefreshDatabaseWithRequiredPackageMigrations
{
    use RefreshDatabase {
        refreshTestDatabase as private laravelRefreshTestDatabase;
    }

    /**
     * @var list<string>
     */
    private const REQUIRED_PACKAGE_MIGRATIONS = [
        '2026_05_20_000001_create_pii_erasure_marker_dedupes_table',
        '2026_05_20_000002_create_pii_subject_event_links_table',
        '2026_05_20_000003_create_photon_draft_aggregate_locks_table',
        '2026_05_27_000001_add_profile_branch_updated_resume_index',
    ];

    protected function refreshTestDatabase()
    {
        if ($this->requiredPackageMigrationsAreMissing()) {
            RefreshDatabaseState::$migrated = false;
        }

        $this->laravelRefreshTestDatabase();
    }

    protected function requiredPackageMigrationsAreMissing(): bool
    {
        try {
            $connection = $this->app->make('db')->connection();
            $schema = $connection->getSchemaBuilder();

            if (! $schema->hasTable('migrations')) {
                return true;
            }

            if (! $schema->hasTable('photon_draft_aggregate_locks')) {
                return true;
            }

            $ranMigrations = $connection->table('migrations')
                ->whereIn('migration', self::REQUIRED_PACKAGE_MIGRATIONS)
                ->pluck('migration')
                ->all();
        } catch (Throwable) {
            return true;
        }

        sort($ranMigrations);
        $requiredMigrations = self::REQUIRED_PACKAGE_MIGRATIONS;
        sort($requiredMigrations);

        return $ranMigrations !== $requiredMigrations;
    }
}
