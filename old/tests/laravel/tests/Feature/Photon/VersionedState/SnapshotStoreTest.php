<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Snapshot;
use Init\Photon\VersionedState\SnapshotStore;

it('saves and loads the latest valid snapshot with payload round-trip', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();

    $store->save('profile', $aggregateId, atAggregateVersion: 5, payload: ['name' => 'Ada'], schemaVersion: 1);
    $store->save('profile', $aggregateId, atAggregateVersion: 12, payload: ['name' => 'Ada Lovelace'], schemaVersion: 1);

    $latest = $store->loadLatestValid('profile', $aggregateId);

    expect($latest)->toBeInstanceOf(Snapshot::class)
        ->and($latest->atAggregateVersion)->toBe(12)
        ->and($latest->payload)->toBe(['name' => 'Ada Lovelace'])
        ->and($latest->schemaVersion)->toBe(1)
        ->and($latest->aggregateType)->toBe('profile')
        ->and($latest->aggregateId)->toBe($aggregateId);
});

it('returns null when no snapshot exists', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    expect($store->loadLatestValid('profile', (string) Str::uuid7()))->toBeNull();
});

it('refreshes the stored payload when saving the same aggregate version again', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();

    $store->save('profile', $aggregateId, 5, ['k' => 1], 1);
    $store->save('profile', $aggregateId, 5, ['k' => 2], 1);

    expect($store->loadLatestValid('profile', $aggregateId)?->payload)->toBe(['k' => 2]);
});

it('invalidateFrom marks snapshots at_aggregate_version >= X and falls back to earlier valid snapshot', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();

    $store->save('profile', $aggregateId, 3, ['v' => 3], 1);
    $store->save('profile', $aggregateId, 7, ['v' => 7], 1);
    $store->save('profile', $aggregateId, 11, ['v' => 11], 1);

    $count = $store->invalidateFrom('profile', $aggregateId, 7);
    expect($count)->toBe(2);

    $latest = $store->loadLatestValid('profile', $aggregateId);
    expect($latest)->not->toBeNull()
        ->and($latest->atAggregateVersion)->toBe(3);

    // Calling again is a no-op (already invalidated rows are skipped).
    expect($store->invalidateFrom('profile', $aggregateId, 7))->toBe(0);
});

it('invalidateFrom is scoped per aggregate (does not bleed across aggregates)', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $a = (string) Str::uuid7();
    $b = (string) Str::uuid7();

    $store->save('profile', $a, 5, [], 1);
    $store->save('profile', $b, 5, [], 1);

    $store->invalidateFrom('profile', $a, 5);

    expect($store->loadLatestValid('profile', $a))->toBeNull()
        ->and($store->loadLatestValid('profile', $b))->not->toBeNull();
});

it('persists invalidated_at as a real timestamp', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();
    $store->save('profile', $aggregateId, 1, [], 1);
    $store->invalidateFrom('profile', $aggregateId, 1);

    $row = DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $aggregateId)
        ->first();

    expect($row->invalidated_at)->not->toBeNull();
});

it('skips boundary lookups when save already received complete coverage metadata', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();
    $createdAt = new \DateTimeImmutable('2026-05-20 10:00:00.000000', new \DateTimeZone('UTC'));
    $coveredUntilRecordedAt = new \DateTimeImmutable('2026-05-20 10:00:01.000000', new \DateTimeZone('UTC'));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $store->save(
        'profile',
        $aggregateId,
        atAggregateVersion: 3,
        payload: ['name' => 'Ada'],
        schemaVersion: 1,
        createdAt: $createdAt,
        coveredUntilAppendOrder: 42,
        coveredUntilRecordedAt: $coveredUntilRecordedAt,
    );
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $boundaryQueries = $queries->filter(function (array $entry): bool {
        $query = strtolower((string) ($entry['query'] ?? ''));

        return str_contains($query, 'photon_event_write_guards as "guards"')
            && str_contains($query, 'join "photon_events" as "events"');
    });

    $snapshot = $store->loadLatestValid('profile', $aggregateId);

    expect($boundaryQueries)->toHaveCount(0)
        ->and($snapshot)->not->toBeNull()
        ->and($snapshot->coveredUntilAppendOrder)->toBe(42)
        ->and($snapshot->coveredUntilRecordedAt?->format('Y-m-d H:i:s.u'))->toBe('2026-05-20 10:00:01.000000');
});

it('prunes invalidated snapshots in configurable chunks for large batches', function (): void {
    /** @var SnapshotStore $store */
    $store = app(SnapshotStore::class);
    $aggregateId = (string) Str::uuid7();
    $rows = [];

    foreach (range(1, 1000) as $version) {
        $rows[] = [
            'aggregate_type' => 'profile',
            'aggregate_id' => $aggregateId,
            'at_aggregate_version' => $version,
            'payload' => json_encode(['version' => $version], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'created_at' => '2026-05-01 00:00:00.000000',
            'covered_until_append_order' => $version,
            'covered_until_recorded_at' => '2026-05-01 00:00:00.000000',
            'invalidated_at' => '2026-05-01 00:00:00.000000',
        ];
    }

    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('aggregate_snapshots')->insert($chunk);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $deleted = $store->pruneInvalidated(keepDays: 10, chunkSize: 40);
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $deleteQueries = $queries->filter(fn (array $entry): bool => str_starts_with(strtolower((string) ($entry['query'] ?? '')), 'delete'));

    expect($deleted)->toBe(1000)
        ->and($deleteQueries)->toHaveCount(25)
        ->and(DB::table('aggregate_snapshots')
            ->where('aggregate_type', 'profile')
            ->where('aggregate_id', $aggregateId)
            ->count())->toBe(0);
});
