<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

function loadPhotonSiteSettingsMigration(): Migration
{
    $path = base_path('vendor/init/settings/database/migrations/2026_04_01_120000_create_photon_site_settings_table.php');

    return require $path;
}

it('creates photon_site_settings and rolls back cleanly', function (): void {
    $migration = loadPhotonSiteSettingsMigration();

    if (! Schema::hasTable('photon_site_settings')) {
        $migration->up();
    }

    expect(Schema::hasTable('photon_site_settings'))->toBeTrue();

    foreach (['setting_key', 'payload', 'created_at', 'updated_at'] as $column) {
        expect(Schema::hasColumn('photon_site_settings', $column))->toBeTrue("missing column {$column}");
    }

    try {
        $migration->down();
        expect(Schema::hasTable('photon_site_settings'))->toBeFalse();

        $migration->down();
        expect(Schema::hasTable('photon_site_settings'))->toBeFalse();
    } finally {
        $migration->up();
    }
});

it('is auto-loaded from the init/settings package by loadMigrationsFrom', function (): void {
    $loaded = collect(app('migrator')->paths())
        ->merge([database_path('migrations')]);

    $found = $loaded->contains(function (string $path): bool {
        return is_file($path . '/2026_04_01_120000_create_photon_site_settings_table.php');
    });

    expect($found)->toBeTrue('photon_site_settings migration must be loaded from init/settings');
});
