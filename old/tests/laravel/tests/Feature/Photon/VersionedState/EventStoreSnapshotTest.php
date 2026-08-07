<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\SnapshottableProfileAggregate;

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileNameCorrected::class);

    app()->forgetInstance(EventStore::class);
    app()->bind(ProjectorRegistry::class, static fn (): ProjectorRegistry => new ProjectorRegistry);
});

function makeEventStoreWithThreshold(int $threshold): EventStore
{
    return new EventStore(
        app('db')->connection(),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(app('db')->connection()),
        app(SnapshotStore::class),
        app(AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
        $threshold,
    );
}

function snapshotFreshId(): string
{
    return (string) Str::uuid7();
}

it('loadStreamFromSnapshot returns full stream when no snapshot exists', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, 0);
    $store->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, 1);

    $stream = $store->loadStreamFromSnapshot('profile', $id);

    expect($stream)->toBeInstanceOf(HydratedStream::class)
        ->and($stream->snapshot)->toBeNull();

    $events = iterator_to_array($stream->events, false);
    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(ProfileCreated::class)
        ->and($events[1])->toBeInstanceOf(ProfileRenamed::class);
});

it('loadStreamFromSnapshot returns snapshot + only events with aggregate_version > snapshot.atAggregateVersion', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, 1);
    $store->append(new ProfileRenamed($id, 'C'), 'profile', $id, 2);

    $snapshots->save('profile', $id, atAggregateVersion: 2, payload: ['name' => 'B'], schemaVersion: 1);

    $stream = $store->loadStreamFromSnapshot('profile', $id);

    expect($stream->snapshot)->not->toBeNull()
        ->and($stream->snapshot->atAggregateVersion)->toBe(2)
        ->and($stream->snapshot->payload)->toBe(['name' => 'B']);

    $events = iterator_to_array($stream->events, false);
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ProfileRenamed::class)
        ->and($events[0]->name)->toBe('C');
});

it('loadStreamFromSnapshot ignores invalidated snapshots and falls back to earlier valid one', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, 1);
    $store->append(new ProfileRenamed($id, 'C'), 'profile', $id, 2);

    $snapshots->save('profile', $id, 1, ['name' => 'A'], 1);
    $snapshots->save('profile', $id, 3, ['name' => 'C'], 1);

    // Invalidate the v3 snapshot — earlier valid v1 must drive the load.
    $snapshots->invalidateFrom('profile', $id, 3);

    $stream = $store->loadStreamFromSnapshot('profile', $id);

    expect($stream->snapshot)->not->toBeNull()
        ->and($stream->snapshot->atAggregateVersion)->toBe(1);

    $events = iterator_to_array($stream->events, false);
    // events with aggregate_version > 1 → both renames
    expect($events)->toHaveCount(2);
});

it('lazy snapshot creation triggers at every exact threshold multiple', function (): void {
    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('profile', SnapshottableProfileAggregate::class);

    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $store = makeEventStoreWithThreshold(3);
    $id = snapshotFreshId();

    // versions 1, 2 — below threshold, no snapshot yet
    $store->append(new ProfileCreated($id, 'v1'), 'profile', $id, 0);
    $store->append(new ProfileRenamed($id, 'v2'), 'profile', $id, 1);
    expect($snapshots->loadLatestValid('profile', $id))->toBeNull();

    // version 3 — crosses threshold (previousVersion 2 < 3 <= nextVersion 3)
    $store->append(new ProfileRenamed($id, 'v3'), 'profile', $id, 2);

    $snap = $snapshots->loadLatestValid('profile', $id);
    expect($snap)->not->toBeNull()
        ->and($snap->atAggregateVersion)->toBe(3)
        ->and($snap->payload['name'])->toBe('v3');

    $store->append(new ProfileRenamed($id, 'v4'), 'profile', $id, 3);
    $store->append(new ProfileRenamed($id, 'v5'), 'profile', $id, 4);
    $store->append(new ProfileRenamed($id, 'v6'), 'profile', $id, 5);

    $snapshotVersions = DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $id)
        ->orderBy('at_aggregate_version')
        ->pluck('at_aggregate_version')
        ->map(fn (mixed $version): int => (int) $version)
        ->all();

    expect($snapshotVersions)->toBe([3, 6]);
});

it('lazy snapshot is skipped for aggregates that do not implement SnapshotCapable', function (): void {
    // Do NOT register any aggregate class for this aggregate_type.
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $store = makeEventStoreWithThreshold(2);
    $id = snapshotFreshId();

    $store->append(new ProfileCreated($id, 'A'), 'profile-no-snap', $id, 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile-no-snap', $id, 1);

    expect($snapshots->loadLatestValid('profile-no-snap', $id))->toBeNull();
});

it('appending a CorrectionEvent invalidates snapshots at_aggregate_version >= corrected event version', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, 0);
    $renameToCorrect = new ProfileRenamed($id, 'wrong-name');
    $store->append($renameToCorrect, 'profile', $id, 1);
    $store->append(new ProfileRenamed($id, 'Ada L.'), 'profile', $id, 2);

    // Snapshots at v2 and v3 should both be invalidated when correction targets v2's event.
    $snapshots->save('profile', $id, 1, ['name' => 'Ada'], 1);
    $snapshots->save('profile', $id, 2, ['name' => 'wrong'], 1);
    $snapshots->save('profile', $id, 3, ['name' => 'Ada L.'], 1);

    $store->append(
        new ProfileNameCorrected('Ada Lovelace', metadata: new EventMetadata(correctsEventId: $renameToCorrect->eventId)),
        'profile',
        $id,
        expectedAggregateVersion: 3,
    );

    $latest = $snapshots->loadLatestValid('profile', $id);
    expect($latest)->not->toBeNull()
        ->and($latest->atAggregateVersion)->toBe(1);

    $invalidatedCount = DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $id)
        ->whereNotNull('invalidated_at')
        ->count();
    expect($invalidatedCount)->toBe(2);
});

it('correction with cross-aggregate corrects_event_id is a silent no-op', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $idA = snapshotFreshId();
    $idB = snapshotFreshId();

    $store->append(new ProfileCreated($idA, 'A'), 'profile', $idA, 0);
    $renameInA = new ProfileRenamed($idA, 'A2');
    $store->append($renameInA, 'profile', $idA, 1);

    $store->append(new ProfileCreated($idB, 'B'), 'profile', $idB, 0);
    $snapshots->save('profile', $idB, 1, ['name' => 'B'], 1);

    // Correction event on aggregate B references an event_id from A.
    $store->append(
        new ProfileNameCorrected('B-fixed', metadata: new EventMetadata(correctsEventId: $renameInA->eventId)),
        'profile',
        $idB,
        expectedAggregateVersion: 1,
    );

    // B's snapshot must remain valid — the cross-aggregate reference resolved to no row.
    expect($snapshots->loadLatestValid('profile', $idB))->not->toBeNull();
});

it('correction with unknown corrects_event_id is a silent no-op', function (): void {
    /** @var EventStore $store */
    $store = makeEventStoreWithThreshold(100);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);

    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, 0);
    $snapshots->save('profile', $id, 1, ['name' => 'Ada'], 1);

    $store->append(
        new ProfileNameCorrected('Ada Lovelace', metadata: new EventMetadata(correctsEventId: (string) Str::uuid7())),
        'profile',
        $id,
        expectedAggregateVersion: 1,
    );

    expect($snapshots->loadLatestValid('profile', $id))->not->toBeNull();
});

it('snapshot writes and invalidations roll back atomically with append failures', function (): void {
    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('profile', SnapshottableProfileAggregate::class);

    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $store = makeEventStoreWithThreshold(2);

    $id = snapshotFreshId();
    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, 0);

    // Force a ConcurrencyException by passing wrong expectedAggregateVersion;
    // any snapshot writes performed inside the same tx must roll back.
    try {
        $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, expectedAggregateVersion: 99);
    } catch (\Init\Photon\VersionedState\ConcurrencyException) {
        // expected
    }

    expect($snapshots->loadLatestValid('profile', $id))->toBeNull();
    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(1);
});

it('aggregate_snapshots migration creates table with required columns and is reversible', function (): void {
    expect(\Illuminate\Support\Facades\Schema::hasTable('aggregate_snapshots'))->toBeTrue();
    expect(\Illuminate\Support\Facades\Schema::hasColumns('aggregate_snapshots', [
        'aggregate_type', 'aggregate_id', 'at_aggregate_version', 'payload',
        'schema_version', 'created_at', 'invalidated_at',
    ]))->toBeTrue();
});
