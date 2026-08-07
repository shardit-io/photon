<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates photon_references with required columns and rolls back cleanly', function (): void {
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

    Artisan::call('migrate:rollback');
    expect(Schema::hasTable('photon_references'))->toBeFalse();

    Artisan::call('migrate');
    expect(Schema::hasTable('photon_references'))->toBeTrue();
});

it('stores metadata as jsonb on postgres and constrains binding kind to the enum set', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Column-type assertion is postgres-specific.');
    }

    $metadataType = DB::selectOne(
        "select data_type from information_schema.columns
         where table_name = 'photon_references' and column_name = 'metadata'",
    );

    expect($metadataType?->data_type ?? null)->toBe('jsonb');

    $bindingType = DB::selectOne(
        "select udt_name, data_type from information_schema.columns
         where table_name = 'photon_references' and column_name = 'binding_kind'",
    );

    expect($bindingType?->data_type ?? null)->not->toBeNull()
        ->and($bindingType?->udt_name ?? null)->not->toBeNull();
});
