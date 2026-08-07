<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

/**
 * Cross-connection concurrency proofs.
 *
 * The test uses two real Postgres connections (cloned from the default
 * 'pgsql' config) that are NOT wrapped by RefreshDatabase's outer
 * transaction. RefreshDatabase only wraps the default 'pgsql' connection;
 * pgsql_concurrency_a and pgsql_concurrency_b open their own real
 * transactions, so pg_advisory_xact_lock + SELECT ... FOR UPDATE are
 * exercised across distinct backends — the actual mechanism the slice
 * relies on for per-aggregate serialization.
 *
 * photon_events is cleaned (TRUNCATE) on the concurrency connection both
 * before and after each test so it does not leak rows back into the
 * shared postgres_test database between runs.
 */
beforeEach(function (): void {
    $base = config('database.connections.pgsql');
    config([
        'database.connections.pgsql_concurrency_a' => $base,
        'database.connections.pgsql_concurrency_b' => $base,
    ]);
    DB::purge('pgsql_concurrency_a');
    DB::purge('pgsql_concurrency_b');

    DB::connection('pgsql_concurrency_a')->statement('TRUNCATE TABLE photon_events');

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);

    app()->bind(ProjectorRegistry::class, static fn (): ProjectorRegistry => new ProjectorRegistry);
});

afterEach(function (): void {
    DB::connection('pgsql_concurrency_a')->statement('TRUNCATE TABLE photon_events');
    DB::disconnect('pgsql_concurrency_a');
    DB::disconnect('pgsql_concurrency_b');
});

function makeStore(string $connection): EventStore
{
    return new EventStore(
        DB::connection($connection),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(DB::connection($connection)),
        new \Init\Photon\VersionedState\SnapshotStore(DB::connection($connection)),
        app(\Init\Photon\VersionedState\AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
    );
}

it('serializes concurrent appends across two real Postgres connections via ConcurrencyException', function (): void {
    $storeA = makeStore('pgsql_concurrency_a');
    $storeB = makeStore('pgsql_concurrency_b');

    $id = (string) Str::uuid7();

    // Connection A wins the first append (expected=0 against an empty stream).
    $storeA->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);

    // Connection B, *running in its own transaction*, attempts to append at
    // the now-stale version=0. It must see A's committed row through the
    // FOR UPDATE read and reject with actualVersion=1.
    try {
        $storeB->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 0);
        expect(false)->toBeTrue('expected ConcurrencyException across connections');
    } catch (ConcurrencyException $e) {
        expect($e->aggregateType)->toBe('profile')
            ->and($e->aggregateId)->toBe($id)
            ->and($e->expectedVersion)->toBe(0)
            ->and($e->actualVersion)->toBe(1);
    }

    // Connection B then catches up with the correct expected version and wins.
    $storeB->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 1);

    $count = (int) DB::connection('pgsql_concurrency_a')->table('photon_events')
        ->where('aggregate_id', $id)->count();
    expect($count)->toBe(2);
});

it('blocks a second connection on the per-aggregate advisory lock while a writer holds it', function (): void {
    $id = (string) Str::uuid7();
    $key = 'profile:'.$id;

    $connA = DB::connection('pgsql_concurrency_a');
    $connB = DB::connection('pgsql_concurrency_b');

    // Force fresh PDO handles so beginTransaction() opens real backends.
    $connA->reconnect();
    $connB->reconnect();

    $connA->beginTransaction();

    try {
        // A acquires the per-aggregate advisory lock inside its open tx.
        $connA->select('SELECT pg_advisory_xact_lock(hashtext(?)) AS locked', [$key]);

        // B uses pg_try_advisory_xact_lock to PROBE without blocking the test.
        // Because A's tx still holds the lock, B's try must return false.
        $row = $connB->selectOne('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS got', [$key]);
        expect((bool) $row->got)->toBeFalse();
    } finally {
        $connA->commit();
    }

    // After A commits, A's xact lock is released. A fresh probe from B in a
    // new (auto-) transaction must now succeed.
    $row = $connB->selectOne('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS got', [$key]);
    expect((bool) $row->got)->toBeTrue();
});

it('rejects two appends racing for the same first-write slot (expected=0 twice)', function (): void {
    $storeA = makeStore('pgsql_concurrency_a');
    $storeB = makeStore('pgsql_concurrency_b');

    $id = (string) Str::uuid7();

    $storeA->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);

    try {
        $storeB->append(new ProfileCreated($id, 'Other'), 'profile', $id, expectedAggregateVersion: 0);
        expect(false)->toBeTrue('expected first-write race to throw');
    } catch (ConcurrencyException $e) {
        expect($e->expectedVersion)->toBe(0)
            ->and($e->actualVersion)->toBe(1);
    }

    $count = (int) DB::connection('pgsql_concurrency_a')->table('photon_events')
        ->where('aggregate_id', $id)->count();
    expect($count)->toBe(1);
});
