<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

function loadSettingsLocalesMigration(): Migration
{
    $path = base_path('vendor/init/settings/database/migrations/0001_01_01_000000_create_settings_locales_table.php');

    return require $path;
}

it('creates settings_locales and rolls back cleanly', function (): void {
    $migration = loadSettingsLocalesMigration();

    if (! Schema::hasTable('settings_locales')) {
        $migration->up();
    }

    expect(Schema::hasTable('settings_locales'))->toBeTrue();

    foreach (['code', 'label', 'status', 'is_default', 'sort_order', 'created_at', 'updated_at'] as $column) {
        expect(Schema::hasColumn('settings_locales', $column))->toBeTrue("missing column {$column}");
    }

    try {
        $migration->down();
        expect(Schema::hasTable('settings_locales'))->toBeFalse();

        $migration->down();
        expect(Schema::hasTable('settings_locales'))->toBeFalse();
    } finally {
        $migration->up();
    }
});
