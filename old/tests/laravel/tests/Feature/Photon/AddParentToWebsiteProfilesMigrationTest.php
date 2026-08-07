<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function loadAddParentToWebsiteProfilesMigration(): Migration
{
    $path = database_path('migrations/2026_06_02_000000_add_parent_to_website_profiles_table.php');

    return require $path;
}

it('adds parent_profile_id and index to photon_profiles and rolls back cleanly', function (): void {
    // End the transaction started by RefreshDatabase to allow CONCURRENTLY on PostgreSQL.
    // DDL statements are not rolled back by transactions anyway, and this test
    // manually leaves the database in the `up` state at the end.
    if (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $migration = loadAddParentToWebsiteProfilesMigration();

    // Ensure we can rollback cleanly
    $migration->down();

    expect(Schema::hasColumn('photon_profiles', 'parent_profile_id'))->toBeFalse();

    $indexesBefore = collect(Schema::getIndexes('photon_profiles'))
        ->pluck('name')
        ->all();
    expect($indexesBefore)->not->toContain('photon_profiles_parent_profile_id_index');

    // Run migration
    $migration->up();

    expect(Schema::hasColumn('photon_profiles', 'parent_profile_id'))->toBeTrue();

    $indexesAfter = collect(Schema::getIndexes('photon_profiles'))
        ->pluck('name')
        ->all();
    expect($indexesAfter)->toContain('photon_profiles_parent_profile_id_index');

    // Assert idempotency (running up again when it already exists does not throw error)
    $migration->up();

    expect(Schema::hasColumn('photon_profiles', 'parent_profile_id'))->toBeTrue();
});

it('asserts the parent_profile_id is nullable on postgres', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL-specific nullable assertion');
    }

    $rows = DB::select(
        "select is_nullable from information_schema.columns
         where table_name = 'photon_profiles' and column_name = 'parent_profile_id'"
    );

    expect($rows)->not->toBeEmpty()
        ->and($rows[0]->is_nullable)->toBe('YES');
});
