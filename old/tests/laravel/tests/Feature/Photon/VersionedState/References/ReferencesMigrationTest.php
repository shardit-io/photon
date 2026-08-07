<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates photon_references with the documented columns and indexes', function (): void {
    expect(Schema::hasTable('photon_references'))->toBeTrue();

    foreach ([
        'reference_id',
        'source_aggregate_type',
        'source_aggregate_id',
        'target_aggregate_type',
        'target_aggregate_id',
        'binding_kind',
        'pinned_aggregate_version',
        'pinned_time',
        'metadata',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('photon_references', $column))->toBeTrue("missing column {$column}");
    }

    $indexNames = collect(Schema::getIndexes('photon_references'))
        ->pluck('name')
        ->all();

    foreach ([
        'photon_references_source_idx',
        'photon_references_target_idx',
        'photon_references_binding_kind_idx',
    ] as $expectedIndex) {
        expect($indexNames)->toContain($expectedIndex);
    }
});

it('rolls back cleanly with the migration down() method', function (): void {
    $path = base_path('vendor/init/photon/database/migrations/2026_05_12_000000_create_photon_references_table.php');
    expect(is_file($path))->toBeTrue("migration file missing at {$path}");

    $migration = require $path;

    expect(method_exists($migration, 'up'))->toBeTrue()
        ->and(method_exists($migration, 'down'))->toBeTrue();

    $migration->down();
    expect(Schema::hasTable('photon_references'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('photon_references'))->toBeTrue();
});

it('stores metadata as jsonb on postgres', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('jsonb type assertion is postgres-specific.');
    }

    $rows = DB::select(
        "select column_name, data_type from information_schema.columns
         where table_name = 'photon_references' and column_name = 'metadata'",
    );

    expect($rows)->not->toBeEmpty()
        ->and($rows[0]->data_type)->toBe('jsonb');
});
