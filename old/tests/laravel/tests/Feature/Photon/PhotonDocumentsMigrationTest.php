<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

function loadPhotonDocumentsMigration(): Migration
{
    $path = base_path('vendor/init/photon/database/migrations/2026_03_30_181634_create_photon_documents_table.php');

    return require $path;
}

it('creates photon_documents and rolls back cleanly', function (): void {
    $migration = loadPhotonDocumentsMigration();

    if (! Schema::hasTable('photon_documents')) {
        $migration->up();
    }

    expect(Schema::hasTable('photon_documents'))->toBeTrue();

    foreach (['id', 'document_key', 'name', 'route', 'document', 'created_at', 'updated_at'] as $column) {
        expect(Schema::hasColumn('photon_documents', $column))->toBeTrue("missing column {$column}");
    }

    try {
        $migration->down();
        expect(Schema::hasTable('photon_documents'))->toBeFalse();

        $migration->down();
        expect(Schema::hasTable('photon_documents'))->toBeFalse();
    } finally {
        $migration->up();
    }
});

it('is auto-loaded from the init/photon package by loadMigrationsFrom', function (): void {
    $loaded = collect(app('migrator')->paths())
        ->merge([database_path('migrations')]);

    $found = $loaded->contains(function (string $path): bool {
        return is_file($path . '/2026_03_30_181634_create_photon_documents_table.php');
    });

    expect($found)->toBeTrue('photon_documents migration must be loaded from init/photon');
});
