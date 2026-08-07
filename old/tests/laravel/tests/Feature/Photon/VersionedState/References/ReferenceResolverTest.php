<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\BindingKind;
use Init\Photon\VersionedState\References\Events\ReferenceCreated;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\References\ReferenceProjector;
use Init\Photon\VersionedState\References\ReferenceRepository;
use Init\Photon\VersionedState\References\ReferenceResolver;
use Init\Photon\VersionedState\References\SampleManifest;
use Init\Photon\VersionedState\SnapshotStore;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationDeleted;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationHealthChecked;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationRetitled;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationTitleCorrected;

beforeEach(function (): void {
    PublicationAggregate::$appliedEvents = 0;

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(PublicationCreated::class);
    $types->register(PublicationRetitled::class);
    $types->register(PublicationDeleted::class);
    $types->register(PublicationTitleCorrected::class);
    $types->register(PublicationHealthChecked::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('publication', PublicationAggregate::class);
});

function makeReference(string $referenceId, ?string $targetType, ?string $targetId, Binding $binding): Reference
{
    return new Reference(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: $targetType,
        targetAggregateId: $targetId,
        binding: $binding,
    );
}

function seedPublicationEvent(
    string $publicationId,
    \Init\Photon\VersionedState\Event $event,
    int $aggregateVersion,
    string $recordedAt,
    ?string $effectiveAt = null,
): void
{
    app(EventStore::class)->append(
        $event,
        'publication',
        $publicationId,
        expectedAggregateVersion: $event instanceof DoesNotIncrementAggregateVersion
            ? $aggregateVersion
            : $aggregateVersion - 1,
        context: new AppendContext(
            effectiveAt: new DateTimeImmutable($effectiveAt ?? $recordedAt, new DateTimeZone('UTC')),
            recordedAt: new DateTimeImmutable($recordedAt, new DateTimeZone('UTC')),
        ),
    );
}

it('resolves a Live binding through the ProjectionModelRegistry', function (): void {
    Schema::create('test_publication_models', function ($table): void {
        $table->uuid('id')->primary();
        $table->string('title');
        $table->timestamps();
    });

    $modelClass = new class extends Model {
        protected $table = 'test_publication_models';
        public $incrementing = false;
        protected $keyType = 'string';
        protected $guarded = [];
    };

    /** @var ProjectionModelRegistry $registry */
    $registry = app(ProjectionModelRegistry::class);
    $registry->register('publication', $modelClass::class);

    $pubId = (string) Str::uuid7();
    $modelClass::query()->create(['id' => $pubId, 'title' => 'Hello']);

    $ref = makeReference((string) Str::uuid7(), 'publication', $pubId, new Binding(kind: BindingKind::Live));

    /** @var ReferenceResolver $resolver */
    $resolver = app(ReferenceResolver::class);
    $resolved = $resolver->resolve($ref);

    expect($resolved)->not->toBeNull()
        ->and($resolved->id)->toBe($pubId)
        ->and($resolved->title)->toBe('Hello');

    Schema::drop('test_publication_models');
});

it('returns null for a Live binding when the projection is missing (dangling)', function (): void {
    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        new Binding(kind: BindingKind::Live),
    );

    expect(app(ReferenceResolver::class)->resolve($ref))->toBeNull();
});

it('resolves a PinnedRevision binding by replaying events up to the version', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $pubId = (string) Str::uuid7();

    $store->append(new PublicationCreated($pubId, 'v1 title'), 'publication', $pubId, expectedAggregateVersion: 0);
    $store->append(new PublicationRetitled('v2 title'), 'publication', $pubId, expectedAggregateVersion: 1);
    $store->append(new PublicationRetitled('v3 title'), 'publication', $pubId, expectedAggregateVersion: 2);

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 2),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v2 title')
        ->and($resolved->version())->toBe(2);
});

it('returns null for a PinnedRevision binding when the target stream is empty (pre-creation pin)', function (): void {
    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 99),
    );

    expect(app(ReferenceResolver::class)->resolve($ref))->toBeNull();
});

it('resolves a PinnedTime binding by replaying events effective at or before the timestamp', function (): void {
    $pubId = (string) Str::uuid7();
    seedPublicationEvent($pubId, new PublicationCreated($pubId, 'first'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($pubId, new PublicationRetitled('second'), 2, '2026-05-11 10:02:00.000000');
    $cut = new DateTimeImmutable('2026-05-11 10:01:00.000000', new DateTimeZone('UTC'));

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('first')
        ->and($resolved->version())->toBe(1);
});

it('uses effective_at instead of recorded_at for PinnedTime replay', function (): void {
    $pubId = (string) Str::uuid7();
    seedPublicationEvent(
        $pubId,
        new PublicationCreated($pubId, 'draft'),
        1,
        '2026-05-11 10:00:00.000000',
    );
    seedPublicationEvent(
        $pubId,
        new PublicationRetitled('scheduled title'),
        2,
        '2026-05-11 10:30:00.000000',
        '2026-05-11 12:00:00.000000',
    );
    $cut = new DateTimeImmutable('2026-05-11 11:00:00.000000', new DateTimeZone('UTC'));

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('draft')
        ->and($resolved->version())->toBe(1);
});

it('returns null for a PinnedTime binding pointing before the first event (pre-creation)', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $pubId = (string) Str::uuid7();

    $before = new DateTimeImmutable('1990-01-01T00:00:00Z');
    $store->append(new PublicationCreated($pubId, 'first'), 'publication', $pubId, expectedAggregateVersion: 0);

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $before),
    );

    expect(app(ReferenceResolver::class)->resolve($ref))->toBeNull();
});

it('flags a deleted target by replaying a terminal event into the aggregate state', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $pubId = (string) Str::uuid7();

    $store->append(new PublicationCreated($pubId, 'title'), 'publication', $pubId, expectedAggregateVersion: 0);
    $store->append(new PublicationDeleted, 'publication', $pubId, expectedAggregateVersion: 1);

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 2),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->deleted)->toBeTrue();
});

it('resolves a Sample binding from the SampleManifest', function (): void {
    /** @var SampleManifest $manifest */
    $manifest = app(SampleManifest::class);
    $manifest->set('hero-banner', ['title' => 'Sample Hero', 'image' => '/sample.png']);

    $ref = makeReference(
        (string) Str::uuid7(),
        null,
        null,
        new Binding(kind: BindingKind::Sample, metadata: ['sample_id' => 'hero-banner']),
    );

    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBe(['title' => 'Sample Hero', 'image' => '/sample.png']);
});

it('returns null for a Sample binding whose sample_id is missing from the manifest', function (): void {
    $ref = makeReference(
        (string) Str::uuid7(),
        null,
        null,
        new Binding(kind: BindingKind::Sample, metadata: ['sample_id' => 'unknown']),
    );

    expect(app(ReferenceResolver::class)->resolve($ref))->toBeNull();
});

it('replays only the suffix after a snapshot for PinnedRevision resolution', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $pubId = (string) Str::uuid7();

    $store->append(new PublicationCreated($pubId, 'v1'), 'publication', $pubId, expectedAggregateVersion: 0);
    for ($version = 2; $version <= 200; $version++) {
        $store->append(
            new PublicationRetitled("v{$version}"),
            'publication',
            $pubId,
            expectedAggregateVersion: $version - 1,
        );
    }

    $snapshots->save(
        'publication',
        $pubId,
        atAggregateVersion: 190,
        payload: [
            'publication_id' => $pubId,
            'title' => 'v190',
            'deleted' => false,
            'version' => 190,
        ],
        schemaVersion: 1,
    );

    PublicationAggregate::$appliedEvents = 0;

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 195),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v195')
        ->and($resolved->version())->toBe(195)
        ->and(PublicationAggregate::$appliedEvents)->toBe(195);
});

it('replays only the suffix after a snapshot for PinnedTime resolution', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $pubId = (string) Str::uuid7();
    $baseTime = new DateTimeImmutable('2026-05-11 10:00:00.000000', new DateTimeZone('UTC'));

    seedPublicationEvent($pubId, new PublicationCreated($pubId, 'v1'), 1, '2026-05-11 10:00:00.000000');
    for ($version = 2; $version <= 120; $version++) {
        $recordedAt = $baseTime->modify('+'.($version - 1).' minutes');
        seedPublicationEvent(
            $pubId,
            new PublicationRetitled("v{$version}"),
            $version,
            $recordedAt->format('Y-m-d H:i:s.u'),
        );
    }

    $snapshots->save(
        'publication',
        $pubId,
        atAggregateVersion: 110,
        payload: [
            'publication_id' => $pubId,
            'title' => 'v110',
            'deleted' => false,
            'version' => 110,
        ],
        schemaVersion: 1,
    );

    PublicationAggregate::$appliedEvents = 0;
    $cut = new DateTimeImmutable('2026-05-11 11:54:59.000000', new DateTimeZone('UTC'));

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v115')
        ->and($resolved->version())->toBe(115)
        ->and(PublicationAggregate::$appliedEvents)->toBe(5);
});

it('includes same-version correction and internal events after a snapshot for PinnedRevision', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $pubId = (string) Str::uuid7();

    seedPublicationEvent($pubId, new PublicationCreated($pubId, 'draft'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($pubId, new PublicationRetitled('published'), 2, '2026-05-11 10:01:00.000000');

    $snapshots->save(
        'publication',
        $pubId,
        atAggregateVersion: 2,
        payload: [
            'publication_id' => $pubId,
            'title' => 'published',
            'health_check' => '',
            'deleted' => false,
            'version' => 2,
        ],
        schemaVersion: 1,
    );

    seedPublicationEvent($pubId, new PublicationTitleCorrected('corrected'), 2, '2026-05-11 10:02:00.000000');
    seedPublicationEvent($pubId, new PublicationHealthChecked('ok'), 2, '2026-05-11 10:03:00.000000');

    PublicationAggregate::$appliedEvents = 0;

    $ref = makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        Binding::pinnedRevision(2),
    );

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('corrected')
        ->and($resolved->healthCheck)->toBe('ok')
        ->and($resolved->version())->toBe(2)
        ->and(PublicationAggregate::$appliedEvents)->toBe(4);
});

it('resolves PinnedTime boundaries without leaking same-version future state past a snapshot', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $pubId = (string) Str::uuid7();

    seedPublicationEvent($pubId, new PublicationCreated($pubId, 'draft'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($pubId, new PublicationRetitled('published'), 2, '2026-05-11 10:01:00.000000');

    $snapshots->save(
        'publication',
        $pubId,
        atAggregateVersion: 2,
        payload: [
            'publication_id' => $pubId,
            'title' => 'published',
            'health_check' => '',
            'deleted' => false,
            'version' => 2,
        ],
        schemaVersion: 1,
    );

    seedPublicationEvent($pubId, new PublicationTitleCorrected('corrected'), 2, '2026-05-11 10:02:00.000000');
    seedPublicationEvent($pubId, new PublicationHealthChecked('ok'), 2, '2026-05-11 10:03:00.000000');

    $beforeCorrection = app(ReferenceResolver::class)->resolve(makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        Binding::pinnedTime(new DateTimeImmutable('2026-05-11 10:01:30.000000', new DateTimeZone('UTC'))),
    ));
    $afterCorrection = app(ReferenceResolver::class)->resolve(makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        Binding::pinnedTime(new DateTimeImmutable('2026-05-11 10:02:30.000000', new DateTimeZone('UTC'))),
    ));
    $afterInternal = app(ReferenceResolver::class)->resolve(makeReference(
        (string) Str::uuid7(),
        'publication',
        $pubId,
        Binding::pinnedTime(new DateTimeImmutable('2026-05-11 10:03:30.000000', new DateTimeZone('UTC'))),
    ));

    expect($beforeCorrection)->toBeInstanceOf(PublicationAggregate::class)
        ->and($beforeCorrection->title)->toBe('published')
        ->and($beforeCorrection->healthCheck)->toBe('')
        ->and($beforeCorrection->version())->toBe(2);
    expect($afterCorrection)->toBeInstanceOf(PublicationAggregate::class)
        ->and($afterCorrection->title)->toBe('corrected')
        ->and($afterCorrection->healthCheck)->toBe('')
        ->and($afterCorrection->version())->toBe(2);
    expect($afterInternal)->toBeInstanceOf(PublicationAggregate::class)
        ->and($afterInternal->title)->toBe('corrected')
        ->and($afterInternal->healthCheck)->toBe('ok')
        ->and($afterInternal->version())->toBe(2);
});

it('uses a single photon_events read for an empty PinnedTime cutoff', function (): void {
    $eventQueries = [];

    \Illuminate\Support\Facades\DB::listen(static function ($query) use (&$eventQueries): void {
        if (str_contains($query->sql, EventStore::TABLE)) {
            $eventQueries[] = $query->sql;
        }
    });

    $resolved = app(ReferenceResolver::class)->resolve(makeReference(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        Binding::pinnedTime(new DateTimeImmutable('1990-01-01T00:00:00Z')),
    ));

    expect($resolved)->toBeNull()
        ->and($eventQueries)->toHaveCount(1);
});

it('repository round-trips a projected reference through the resolver', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repo */
    $repo = app(ReferenceRepository::class);
    /** @var EventStore $store */
    $store = app(EventStore::class);

    $pubId = (string) Str::uuid7();
    $store->append(new PublicationCreated($pubId, 'persisted'), 'publication', $pubId, expectedAggregateVersion: 0);

    $referenceId = (string) Str::uuid7();
    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: $pubId,
        binding: new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 1),
    ));

    $ref = $repo->find($referenceId);
    expect($ref)->not->toBeNull();

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve($ref);

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('persisted');
});
