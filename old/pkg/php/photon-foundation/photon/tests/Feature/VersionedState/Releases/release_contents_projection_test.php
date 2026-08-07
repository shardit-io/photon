<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;

it('creates release_contents with the composite release identity index and rolls back cleanly', function (): void {
    expect(Schema::hasTable('release_contents'))->toBeTrue();

    foreach ([
        'release_id',
        'aggregate_type',
        'aggregate_id',
        'summary',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('release_contents', $column))->toBeTrue("missing column {$column}");
    }

    expect(Schema::hasColumn('release_contents', 'tenant_id'))->toBeFalse();

    $indexNames = collect(Schema::getIndexes('release_contents'))
        ->pluck('name')
        ->all();

    expect($indexNames)->toContain('release_contents_identity_unique');

    Artisan::call('migrate:rollback');
    expect(Schema::hasTable('release_contents'))->toBeFalse();

    Artisan::call('migrate');
    expect(Schema::hasTable('release_contents'))->toBeTrue();
});

it('stores summary as jsonb on postgres', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Column-type assertion is postgres-specific.');
    }

    $summaryType = DB::selectOne(
        "select data_type from information_schema.columns
         where table_name = 'release_contents' and column_name = 'summary'",
    );

    expect($summaryType?->data_type ?? null)->toBe('jsonb');
});

it('uses the composite identity index for postgres release_id reads', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Explain-plan assertion is postgres-specific.');
    }

    DB::table('release_contents')->delete();

    $targetReleaseId = (string) Str::uuid();
    $rows = [];

    for ($i = 0; $i < 200; $i++) {
        $rows[] = [
            'release_id' => $targetReleaseId,
            'aggregate_type' => 'profile',
            'aggregate_id' => (string) Str::uuid(),
            'summary' => json_encode(['title' => "Draft {$i}"], JSON_THROW_ON_ERROR),
        ];
        $rows[] = [
            'release_id' => (string) Str::uuid(),
            'aggregate_type' => 'profile',
            'aggregate_id' => (string) Str::uuid(),
            'summary' => json_encode(['title' => "Other {$i}"], JSON_THROW_ON_ERROR),
        ];
    }

    DB::table('release_contents')->insert($rows);
    DB::statement('ANALYZE release_contents');
    DB::statement('SET enable_seqscan = off');

    try {
        $planRows = DB::select(
            'EXPLAIN SELECT * FROM release_contents WHERE release_id = ?',
            [$targetReleaseId],
        );
    } finally {
        DB::statement('RESET enable_seqscan');
    }

    $plan = collect($planRows)
        ->map(static fn (object $row): string => (string) (array_values((array) $row)[0] ?? ''))
        ->implode("\n");

    expect($plan)->toContain('release_contents_identity_unique');
});

it('queries rows by release_id and casts summary to array', function (): void {
    $releaseId = (string) Str::uuid();
    $otherReleaseId = (string) Str::uuid();

    DB::table('release_contents')->insert([
        [
            'release_id' => $releaseId,
            'aggregate_type' => 'profile',
            'aggregate_id' => (string) Str::uuid(),
            'summary' => json_encode(['title' => 'Draft A'], JSON_THROW_ON_ERROR),
        ],
        [
            'release_id' => $otherReleaseId,
            'aggregate_type' => 'profile',
            'aggregate_id' => (string) Str::uuid(),
            'summary' => json_encode(['title' => 'Other release'], JSON_THROW_ON_ERROR),
        ],
    ]);

    $rows = ReleaseContentsProjection::query()
        ->where('release_id', $releaseId)
        ->orderBy('aggregate_type')
        ->orderBy('aggregate_id')
        ->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->aggregate_type)->toBe('profile')
        ->and($rows->first()->summary)->toBe(['title' => 'Draft A']);
});

it('rejects direct projection writes outside projector scope', function (): void {
    $projection = new ReleaseContentsProjection([
        'release_id' => (string) Str::uuid(),
        'aggregate_type' => 'profile',
        'aggregate_id' => (string) Str::uuid(),
        'summary' => ['title' => 'Draft B'],
    ]);

    expect(fn () => $projection->save())
        ->toThrow(ProjectionWriteForbiddenException::class);

    expect(fn () => $projection->delete())
        ->toThrow(ProjectionWriteForbiddenException::class);
});

it('rejects builder mutation paths outside projector scope', function (): void {
    $releaseId = (string) Str::uuid();
    $aggregateId = (string) Str::uuid();

    expect(fn () => ReleaseContentsProjection::query()->insert([
        'release_id' => $releaseId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'summary' => json_encode(['title' => 'Blocked'], JSON_THROW_ON_ERROR),
    ]))->toThrow(ProjectionWriteForbiddenException::class);

    expect(fn () => ReleaseContentsProjection::query()
        ->where('release_id', $releaseId)
        ->update(['summary' => json_encode(['title' => 'Blocked'], JSON_THROW_ON_ERROR)]))
        ->toThrow(ProjectionWriteForbiddenException::class);

    expect(fn () => ReleaseContentsProjection::query()
        ->where('release_id', $releaseId)
        ->delete())
        ->toThrow(ProjectionWriteForbiddenException::class);

    expect(fn () => ReleaseContentsProjection::query()->upsert([
        [
            'release_id' => $releaseId,
            'aggregate_type' => 'profile',
            'aggregate_id' => $aggregateId,
            'summary' => json_encode(['title' => 'Blocked'], JSON_THROW_ON_ERROR),
        ],
    ], ['release_id', 'aggregate_type', 'aggregate_id'], ['summary']))
        ->toThrow(ProjectionWriteForbiddenException::class);
});

it('allows builder mutations inside projector scope', function (): void {
    $context = app(ProjectorContext::class);
    $releaseId = (string) Str::uuid();
    $aggregateId = (string) Str::uuid();

    $context->applying(function () use ($releaseId, $aggregateId): void {
        expect(ReleaseContentsProjection::query()->insert([
            'release_id' => $releaseId,
            'aggregate_type' => 'profile',
            'aggregate_id' => $aggregateId,
            'summary' => json_encode(['title' => 'Inserted'], JSON_THROW_ON_ERROR),
        ]))->toBeTrue();

        expect(ReleaseContentsProjection::query()
            ->where('release_id', $releaseId)
            ->update(['summary' => json_encode(['title' => 'Updated'], JSON_THROW_ON_ERROR)]))
            ->toBe(1);

        ReleaseContentsProjection::query()->upsert([
            [
                'release_id' => $releaseId,
                'aggregate_type' => 'profile',
                'aggregate_id' => $aggregateId,
                'summary' => json_encode(['title' => 'Upserted'], JSON_THROW_ON_ERROR),
            ],
        ], ['release_id', 'aggregate_type', 'aggregate_id'], ['summary']);

        expect(ReleaseContentsProjection::query()
            ->where('release_id', $releaseId)
            ->value('summary'))
            ->toBe(['title' => 'Upserted']);

        expect(ReleaseContentsProjection::query()
            ->where('release_id', $releaseId)
            ->delete())
            ->toBe(1);
    });

    expect(ReleaseContentsProjection::query()
        ->where('release_id', $releaseId)
        ->count())
        ->toBe(0);
});
