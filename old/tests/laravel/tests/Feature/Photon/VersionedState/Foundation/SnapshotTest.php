<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\UpcasterRegistry;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\SnapshottableProfileAggregate;

/**
 * Foundation regression coverage for the snapshot lifecycle:
 *  - lazy creation when the threshold boundary is crossed,
 *  - replay-from-snapshot equivalence with full replay,
 *  - snapshot invalidation on a CorrectionEvent with re-fallback to an
 *    earlier valid snapshot,
 *  - full-replay fallback when no valid snapshot remains.
 *
 * Helper names are scoped (`foundationSnapshotEventStore`) to avoid colliding
 * with the global `makeEventStoreWithThreshold` already declared in
 * tests/laravel/tests/Feature/Photon/VersionedState/EventStoreSnapshotTest.php.
 */
beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileNameCorrected::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('profile', SnapshottableProfileAggregate::class);

    app()->forgetInstance(EventStore::class);
    app()->bind(ProjectorRegistry::class, static fn (): ProjectorRegistry => new ProjectorRegistry);
});

function foundationSnapshotEventStore(int $threshold): EventStore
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

function foundationSnapshotHydrate(\Init\Photon\VersionedState\HydratedStream $stream): SnapshottableProfileAggregate
{
    if ($stream->snapshot !== null) {
        $aggregate = SnapshottableProfileAggregate::fromSnapshotPayload(
            $stream->snapshot->payload,
            $stream->snapshot->schemaVersion,
        );
    } else {
        $aggregate = new SnapshottableProfileAggregate;
    }

    foreach ($stream->events as $event) {
        $aggregate->apply($event);
    }

    return $aggregate;
}

it('lazily creates a snapshot when the threshold boundary is crossed', function (): void {
    $store = foundationSnapshotEventStore(threshold: 3);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $id = (string) Str::uuid7();

    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, expectedAggregateVersion: 1);
    expect($snapshots->loadLatestValid('profile', $id))->toBeNull();

    // Append #3 crosses (previousVersion 2 < threshold 3 <= nextVersion 3).
    $store->append(new ProfileRenamed($id, 'C'), 'profile', $id, expectedAggregateVersion: 2);

    $snap = $snapshots->loadLatestValid('profile', $id);
    expect($snap)->not->toBeNull()
        ->and($snap->atAggregateVersion)->toBe(3)
        ->and($snap->payload['name'])->toBe('C')
        ->and($snap->payload['version'])->toBe(3);
});

it('replays from snapshot to identical aggregate state as a full replay', function (): void {
    $store = foundationSnapshotEventStore(threshold: 2);
    $id = (string) Str::uuid7();

    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, expectedAggregateVersion: 1);
    $store->append(new ProfileRenamed($id, 'C'), 'profile', $id, expectedAggregateVersion: 2);
    $store->append(new ProfileRenamed($id, 'D'), 'profile', $id, expectedAggregateVersion: 3);

    // Full replay (no snapshot): start from version 0 and apply every event.
    $full = new SnapshottableProfileAggregate;
    foreach ($store->loadStream('profile', $id) as $event) {
        $full->apply($event);
    }

    // Snapshot-rehydrated replay.
    $fromSnap = foundationSnapshotHydrate($store->loadStreamFromSnapshot('profile', $id));

    expect($fromSnap->name)->toBe($full->name)
        ->and($fromSnap->name)->toBe('D')
        ->and($fromSnap->version())->toBe($full->version())
        ->and($fromSnap->version())->toBe(4);
});

it('falls back to an earlier valid snapshot after a correction invalidates a later one', function (): void {
    $store = foundationSnapshotEventStore(threshold: 2);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $id = (string) Str::uuid7();

    // Crosses threshold once → snapshot A is written at version 2.
    $store->append(new ProfileCreated($id, 'A'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, expectedAggregateVersion: 1);

    $snapAfterFirst = $snapshots->loadLatestValid('profile', $id);
    expect($snapAfterFirst)->not->toBeNull()
        ->and($snapAfterFirst->atAggregateVersion)->toBe(2);

    // Thresholded lazy snapshots now recur, so version 4 is created
    // automatically. The correction below targets an event covered by the
    // later snapshot but not the earlier version-2 snapshot, so
    // SnapshotStore::invalidateFrom must invalidate the later snapshot and
    // leave the earlier one standing.
    $renameToCorrect = new ProfileRenamed($id, 'C');
    $store->append($renameToCorrect, 'profile', $id, expectedAggregateVersion: 2);
    $store->append(new ProfileRenamed($id, 'D'), 'profile', $id, expectedAggregateVersion: 3);

    // Correction targets the v=3 event — invalidates snapshot at v>=3 only.
    $store->append(
        (new ProfileNameCorrected('C-fixed'))->withMetadata(new EventMetadata(
            isCorrection: true,
            correctsEventId: $renameToCorrect->eventId,
        )),
        'profile',
        $id,
        expectedAggregateVersion: 4,
    );

    $latest = $snapshots->loadLatestValid('profile', $id);
    expect($latest)->not->toBeNull()
        ->and($latest->atAggregateVersion)->toBe(2); // fell back to snapshot A

    // Hydrating from this earlier snapshot + suffix events must reflect the correction.
    $aggregate = foundationSnapshotHydrate($store->loadStreamFromSnapshot('profile', $id));
    // Apply order on the suffix is (v=3 'C') → (v=4 'D') → (correction 'C-fixed', does not bump version).
    expect($aggregate->name)->toBe('C-fixed')
        ->and($aggregate->version())->toBe(4);
});

it('falls back to a full replay when a correction invalidates every snapshot', function (): void {
    $store = foundationSnapshotEventStore(threshold: 2);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $id = (string) Str::uuid7();

    $created = new ProfileCreated($id, 'A');
    $store->append($created, 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'B'), 'profile', $id, expectedAggregateVersion: 1);
    expect($snapshots->loadLatestValid('profile', $id))->not->toBeNull();

    // Correct the very first event — invalidates every snapshot at version >= 1.
    $store->append(
        (new ProfileNameCorrected('A-fixed'))->withMetadata(new EventMetadata(
            isCorrection: true,
            correctsEventId: $created->eventId,
        )),
        'profile',
        $id,
        expectedAggregateVersion: 2,
    );

    expect($snapshots->loadLatestValid('profile', $id))->toBeNull();

    // loadStreamFromSnapshot must now stream the full history (snapshot null).
    $stream = $store->loadStreamFromSnapshot('profile', $id);
    expect($stream->snapshot)->toBeNull();

    $aggregate = foundationSnapshotHydrate($stream);
    expect($aggregate->name)->toBe('A-fixed')
        ->and($aggregate->version())->toBe(2);
});
