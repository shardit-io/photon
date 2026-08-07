<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('creates operations with required columns and rolls back cleanly', function (): void {
    expect(Schema::hasTable('operations'))->toBeTrue();

    foreach ([
        'id',
        'kind',
        'status',
        'started_at',
        'completed_at',
        'failure_message',
        'parameters',
        'progress',
        'progress_detail',
        'parent_operation_id',
        'reversibility',
        'actor',
    ] as $column) {
        expect(Schema::hasColumn('operations', $column))->toBeTrue("missing column {$column}");
    }

    expect(Schema::hasColumn('operations', 'tenant_id'))->toBeFalse();

    $indexNames = collect(Schema::getIndexes('operations'))
        ->pluck('name')
        ->all();

    foreach ([
        'operations_status_idx',
        'operations_kind_idx',
        'operations_reversibility_idx',
        'operations_parent_operation_idx',
        'operations_started_at_idx',
    ] as $expectedIndex) {
        expect($indexNames)->toContain($expectedIndex);
    }

    Artisan::call('migrate:rollback', [
        '--path' => realpath(__DIR__.'/../../database/migrations'),
        '--realpath' => true,
        '--force' => true,
    ]);

    expect(Schema::hasTable('operations'))->toBeFalse();

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect(Schema::hasTable('operations'))->toBeTrue();
});

it('stores parameters as jsonb on postgres and constrains reversibility to the enum set', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Column-type assertion is postgres-specific.');
    }

    $parametersType = DB::selectOne(
        "select data_type from information_schema.columns
         where table_name = 'operations' and column_name = 'parameters'",
    );
    $progressType = DB::selectOne(
        "select data_type from information_schema.columns
         where table_name = 'operations' and column_name = 'progress'",
    );
    $progressDetailType = DB::selectOne(
        "select data_type from information_schema.columns
         where table_name = 'operations' and column_name = 'progress_detail'",
    );

    expect($parametersType?->data_type ?? null)->toBe('jsonb');
    expect($progressType?->data_type ?? null)->toBe('jsonb');
    expect($progressDetailType?->data_type ?? null)->toBe('jsonb');

    $reversibilityType = DB::selectOne(
        "select udt_name, data_type from information_schema.columns
         where table_name = 'operations' and column_name = 'reversibility'",
    );

    $constraint = DB::selectOne(
        "select cc.check_clause
         from information_schema.table_constraints tc
         join information_schema.constraint_column_usage ccu
           on tc.constraint_name = ccu.constraint_name
          and tc.constraint_schema = ccu.constraint_schema
         join information_schema.check_constraints cc
           on tc.constraint_name = cc.constraint_name
          and tc.constraint_schema = cc.constraint_schema
         where tc.table_name = 'operations'
           and tc.constraint_type = 'CHECK'
           and ccu.column_name = 'reversibility'
         limit 1",
    );

    expect($reversibilityType?->data_type ?? null)->not->toBeNull()
        ->and((string) ($constraint?->check_clause ?? ''))->toContain('state_only')
        ->and((string) ($constraint?->check_clause ?? ''))->toContain('compensating')
        ->and((string) ($constraint?->check_clause ?? ''))->toContain('irreversible');

    expect(function (): void {
        DB::table('operations')->insert([
            'id' => (string) Str::uuid7(),
            'kind' => 'bulk.invalid',
            'status' => 'started',
            'started_at' => now(),
            'completed_at' => null,
            'failure_message' => null,
            'parameters' => json_encode([], JSON_THROW_ON_ERROR),
            'progress' => json_encode([], JSON_THROW_ON_ERROR),
            'progress_detail' => json_encode([], JSON_THROW_ON_ERROR),
            'parent_operation_id' => null,
            'reversibility' => 'definitely_invalid',
            'actor' => 'System',
        ]);
    })->toThrow(QueryException::class);
});
