<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Serializer;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileNameCorrected::class);
});

function freshAggregateId(): string
{
    return (string) Str::uuid7();
}

function seedDraftRelease(string $releaseId): void
{
    $timestamp = now('UTC')->format('Y-m-d H:i:s.u');

    DB::table('releases')->updateOrInsert(
        ['id' => $releaseId],
        [
            'name' => 'Fixture release '.$releaseId,
            'status' => Release::STATUS_DRAFT,
            'aggregate_version' => 1,
            'scheduled_for' => null,
            'published_at' => null,
            'published_manifest' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ],
    );
}

function eventStoreWithoutProjectors(): EventStore
{
    return new EventStore(
        DB::connection(),
        app(Serializer::class),
        app(\Init\Photon\VersionedState\StoredEventHydrator::class),
        new \Init\Photon\VersionedState\ProjectorRegistry,
        app(\Init\Photon\VersionedState\ProjectorContext::class),
        new \Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore(DB::connection()),
        app(\Init\Photon\VersionedState\SnapshotStore::class),
        app(\Init\Photon\VersionedState\AggregateRegistry::class),
        app(\Init\Photon\VersionedState\CausationContext::class),
        app(\Init\Photon\VersionedState\Operations\OperationInverseRegistry::class),
        app(\Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter::class),
    );
}

it('appends regular events bumping aggregate_version 0 → 1 → 2', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();

    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 1);

    $rows = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->get(['aggregate_version', 'event_type']);

    expect($rows)->toHaveCount(2)
        ->and((int) $rows[0]->aggregate_version)->toBe(1)
        ->and((string) $rows[0]->event_type)->toBe(ProfileCreated::class)
        ->and((int) $rows[1]->aggregate_version)->toBe(2)
        ->and((string) $rows[1]->event_type)->toBe(ProfileRenamed::class);
});

it('keeps aggregate_version unchanged for DoesNotIncrementAggregateVersion events', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();

    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'Ada L.'), 'profile', $id, expectedAggregateVersion: 1);
    $store->append(new ProfileNameCorrected('Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 2);
    $store->append(new ProfileRenamed($id, 'A. L.'), 'profile', $id, expectedAggregateVersion: 2);

    $versions = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->orderBy('recorded_at')
        ->pluck('aggregate_version')
        ->map(fn ($v) => (int) $v)
        ->all();

    expect($versions)->toBe([1, 2, 2, 3]);
});

it('throws ConcurrencyException with expected/actual on stale expectedAggregateVersion', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);

    try {
        $store->append(new ProfileRenamed($id, 'X'), 'profile', $id, expectedAggregateVersion: 0);
        expect(false)->toBeTrue('expected ConcurrencyException');
    } catch (ConcurrencyException $e) {
        expect($e->aggregateType)->toBe('profile')
            ->and($e->aggregateId)->toBe($id)
            ->and($e->expectedVersion)->toBe(0)
            ->and($e->actualVersion)->toBe(1);
    }

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(1);
});

it('skips concurrency check when expectedAggregateVersion is null', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'Ada L.'), 'profile', $id, expectedAggregateVersion: null);

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(2);
});

it('loadStream returns events ordered by aggregate_version with payload + metadata round-tripped', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();

    $correlationA = (string) Str::uuid7();
    $store->append(
        new ProfileCreated($id, 'Ada', metadata: new EventMetadata(correlationId: $correlationA)),
        'profile',
        $id,
        expectedAggregateVersion: 0,
    );
    $store->append(
        new ProfileRenamed($id, 'Ada Lovelace'),
        'profile',
        $id,
        expectedAggregateVersion: 1,
    );

    $events = iterator_to_array($store->loadStream('profile', $id), false);

    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(ProfileCreated::class)
        ->and($events[0]->profileId)->toBe($id)
        ->and($events[0]->name)->toBe('Ada')
        ->and($events[0]->metadata->correlationId)->toBe($correlationA)
        ->and($events[1])->toBeInstanceOf(ProfileRenamed::class)
        ->and($events[1]->name)->toBe('Ada Lovelace');
});

it('loadStream is empty for unknown aggregate', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadStream('profile', freshAggregateId()), false);
    expect($events)->toBe([]);
});

it('loadByRelease/Operation/Correlation return only matching events ordered by recorded_at', function (): void {
    $store = eventStoreWithoutProjectors();

    $idA = freshAggregateId();
    $idB = freshAggregateId();
    $release = (string) Str::uuid7();
    $operation = (string) Str::uuid7();
    $correlation = (string) Str::uuid7();

    seedDraftRelease($release);
    $context = new AppendContext(releaseId: $release, operationId: $operation);

    $store->append(
        new ProfileCreated($idA, 'A', metadata: new EventMetadata(correlationId: $correlation)),
        'profile',
        $idA,
        0,
        $context,
    );
    $store->append(
        new ProfileCreated($idB, 'B', metadata: new EventMetadata(correlationId: $correlation)),
        'profile',
        $idB,
        0,
        $context,
    );
    // Unrelated event without context
    $store->append(new ProfileCreated(freshAggregateId(), 'orphan'), 'profile', freshAggregateId(), 0);

    $byRelease = iterator_to_array($store->loadByRelease($release), false);
    $byOperation = iterator_to_array($store->loadByOperation($operation), false);
    $byCorrelation = iterator_to_array($store->loadByCorrelation($correlation), false);

    expect($byRelease)->toHaveCount(2)
        ->and($byOperation)->toHaveCount(2)
        ->and($byCorrelation)->toHaveCount(2)
        ->and($byCorrelation[0]->metadata->correlationId)->toBe($correlation);
});

it('honors AppendContext recorded_at and effective_at', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshAggregateId();
    $effective = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify('-5 months')
        ->setTime(0, 0);
    $recorded = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify('first day of this month')
        ->setTime(12, 34, 56);

    $store->append(
        new ProfileCreated($id, 'A'),
        'profile',
        $id,
        expectedAggregateVersion: 0,
        context: new AppendContext(effectiveAt: $effective, recordedAt: $recorded),
    );

    $row = DB::table('photon_events')->where('aggregate_id', $id)->first();
    expect((string) $row->effective_at)->toContain($effective->format('Y-m-d'))
        ->and((string) $row->recorded_at)->toContain($recorded->format('Y-m-d'));
});

it('uses Serializer round-trip via EventTypeRegistry on loadStream', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var Serializer $serializer */
    $serializer = app(Serializer::class);
    $id = freshAggregateId();
    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, 0);

    $row = DB::table('photon_events')->where('aggregate_id', $id)->first();
    $envelope = [
        'event_type' => $row->event_type,
        'event_id' => $row->event_id,
        'schema_version' => (int) $row->schema_version,
        'payload' => json_decode((string) $row->payload, true),
        'metadata' => json_decode((string) $row->metadata, true),
    ];
    $expected = $serializer->fromArray($envelope, ProfileCreated::class);

    $loaded = iterator_to_array($store->loadStream('profile', $id), false);
    expect($loaded[0]->eventId)->toBe($expected->eventId)
        ->and($loaded[0]->name)->toBe('Ada');
});
