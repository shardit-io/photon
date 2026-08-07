<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\BindingKind;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\References\ReferenceResolver;
use Init\Photon\VersionedState\References\SampleManifest;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotStore;
use Tests\Feature\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\VersionedState\References\Fixtures\PublicationDeleted;
use Tests\Feature\VersionedState\References\Fixtures\PublicationHealthChecked;
use Tests\Feature\VersionedState\References\Fixtures\PublicationRetitled;
use Tests\Feature\VersionedState\References\Fixtures\PublicationTitleCorrected;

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

function referenceFixture(string $referenceId, ?string $targetType, ?string $targetId, Binding $binding): Reference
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
    Event $event,
    int $aggregateVersion,
    string $recordedAt,
    ?string $effectiveAt = null,
): void
{
    /** @var Serializer $serializer */
    $serializer = app(Serializer::class);
    $envelope = $serializer->toArray($event);

    DB::table(EventStore::TABLE)->insert([
        'event_id' => $event->eventId,
        'aggregate_type' => 'publication',
        'aggregate_id' => $publicationId,
        'aggregate_version' => $aggregateVersion,
        'event_type' => (string) $envelope['event_type'],
        'schema_version' => (int) $envelope['schema_version'],
        'payload' => json_encode($envelope['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'metadata' => json_encode($envelope['metadata'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => $effectiveAt ?? $recordedAt,
        'recorded_at' => $recordedAt,
        'bumps_aggregate_version' => ! $event instanceof DoesNotIncrementAggregateVersion,
    ]);
}

it('resolves a live binding through the projection registry', function (): void {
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

    $publicationId = (string) Str::uuid7();
    $modelClass::query()->create(['id' => $publicationId, 'title' => 'Hello']);

    /** @var ReferenceResolver $resolver */
    $resolver = app(ReferenceResolver::class);
    $resolved = $resolver->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::Live),
    ));

    expect($resolved)->not->toBeNull()
        ->and($resolved->id)->toBe($publicationId)
        ->and($resolved->title)->toBe('Hello');

    Schema::drop('test_publication_models');
});

it('returns null for a live binding when the projection is missing', function (): void {
    expect(app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        new Binding(kind: BindingKind::Live),
    )))->toBeNull();
});

it('resolves a pinned revision binding by replaying events up to the version', function (): void {
    $publicationId = (string) Str::uuid7();
    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'v1 title'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($publicationId, new PublicationRetitled('v2 title'), 2, '2026-05-11 10:01:00.000000');
    seedPublicationEvent($publicationId, new PublicationRetitled('v3 title'), 3, '2026-05-11 10:02:00.000000');

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 2),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v2 title')
        ->and($resolved->version())->toBe(2);
});

it('returns null for a pinned revision binding when the target stream is empty', function (): void {
    expect(app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 99),
    )))->toBeNull();
});

it('resolves a pinned time binding by replaying events effective at or before the timestamp', function (): void {
    $publicationId = (string) Str::uuid7();
    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'first'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($publicationId, new PublicationRetitled('second'), 2, '2026-05-11 10:02:00.000000');
    $cut = new DateTimeImmutable('2026-05-11 10:01:00.000000', new DateTimeZone('UTC'));

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('first')
        ->and($resolved->version())->toBe(1);
});

it('uses effective_at instead of recorded_at for pinned time replay', function (): void {
    $publicationId = (string) Str::uuid7();
    seedPublicationEvent(
        $publicationId,
        new PublicationCreated($publicationId, 'draft'),
        1,
        '2026-05-11 10:00:00.000000',
    );
    seedPublicationEvent(
        $publicationId,
        new PublicationRetitled('scheduled title'),
        2,
        '2026-05-11 10:30:00.000000',
        '2026-05-11 12:00:00.000000',
    );
    $cut = new DateTimeImmutable('2026-05-11 11:00:00.000000', new DateTimeZone('UTC'));

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('draft')
        ->and($resolved->version())->toBe(1);
});

it('returns null for a pinned time binding before the first event', function (): void {
    $publicationId = (string) Str::uuid7();
    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'first'), 1, '2026-05-11 10:00:00.000000');

    expect(app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: new DateTimeImmutable('1990-01-01T00:00:00Z')),
    )))->toBeNull();
});

it('returns a deleted aggregate state when replay reaches the terminal event', function (): void {
    $publicationId = (string) Str::uuid7();
    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'title'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($publicationId, new PublicationDeleted, 2, '2026-05-11 10:01:00.000000');

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 2),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->deleted)->toBeTrue();
});

it('resolves a sample binding from the sample manifest', function (): void {
    /** @var SampleManifest $manifest */
    $manifest = app(SampleManifest::class);
    $manifest->set('hero-banner', ['title' => 'Sample Hero', 'image' => '/sample.png']);

    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        null,
        null,
        new Binding(kind: BindingKind::Sample, metadata: ['sample_id' => 'hero-banner']),
    ));

    expect($resolved)->toBe(['title' => 'Sample Hero', 'image' => '/sample.png']);
});

it('returns null for a sample binding whose sample id is missing', function (): void {
    expect(app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        null,
        null,
        new Binding(kind: BindingKind::Sample, metadata: ['sample_id' => 'unknown']),
    )))->toBeNull();
});

it('replays only the suffix after a snapshot for pinned revision resolution', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $publicationId = (string) Str::uuid7();

    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'v1'), 1, '2026-05-11 10:00:00.000000');
    for ($version = 2; $version <= 200; $version++) {
        seedPublicationEvent(
            $publicationId,
            new PublicationRetitled("v{$version}"),
            $version,
            '2026-05-11 10:'.str_pad((string) (($version - 1) % 60), 2, '0', STR_PAD_LEFT).':00.000000',
        );
    }

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 190,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'v190',
            'deleted' => false,
            'version' => 190,
        ],
        schemaVersion: 1,
    );

    PublicationAggregate::$appliedEvents = 0;

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 195),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v195')
        ->and($resolved->version())->toBe(195)
        ->and(PublicationAggregate::$appliedEvents)->toBe(195);
});

it('replays only the suffix after a snapshot for pinned time resolution', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $publicationId = (string) Str::uuid7();
    $baseTime = new DateTimeImmutable('2026-05-11 10:00:00.000000', new DateTimeZone('UTC'));

    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'v1'), 1, '2026-05-11 10:00:00.000000');
    for ($version = 2; $version <= 120; $version++) {
        $recordedAt = $baseTime->modify('+'.($version - 1).' minutes');
        seedPublicationEvent(
            $publicationId,
            new PublicationRetitled("v{$version}"),
            $version,
            $recordedAt->format('Y-m-d H:i:s.u'),
        );
    }

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 110,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'v110',
            'deleted' => false,
            'version' => 110,
        ],
        schemaVersion: 1,
    );

    PublicationAggregate::$appliedEvents = 0;
    $cut = new DateTimeImmutable('2026-05-11 11:54:59.000000', new DateTimeZone('UTC'));

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        new Binding(kind: BindingKind::PinnedTime, pinnedTime: $cut),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v115')
        ->and($resolved->version())->toBe(115)
        ->and(PublicationAggregate::$appliedEvents)->toBe(5);
});

it('includes same-version correction and internal events after a snapshot for pinned revision', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $publicationId = (string) Str::uuid7();

    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'draft'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($publicationId, new PublicationRetitled('published'), 2, '2026-05-11 10:01:00.000000');

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 2,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'published',
            'health_check' => '',
            'deleted' => false,
            'version' => 2,
        ],
        schemaVersion: 1,
    );

    seedPublicationEvent($publicationId, new PublicationTitleCorrected('corrected'), 2, '2026-05-11 10:02:00.000000');
    seedPublicationEvent($publicationId, new PublicationHealthChecked('ok'), 2, '2026-05-11 10:03:00.000000');

    PublicationAggregate::$appliedEvents = 0;

    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        Binding::pinnedRevision(2),
    ));

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('corrected')
        ->and($resolved->healthCheck)->toBe('ok')
        ->and($resolved->version())->toBe(2)
        ->and(PublicationAggregate::$appliedEvents)->toBe(4);
});

it('resolves pinned time boundaries without leaking same-version future state past a snapshot', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    $publicationId = (string) Str::uuid7();

    seedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'draft'), 1, '2026-05-11 10:00:00.000000');
    seedPublicationEvent($publicationId, new PublicationRetitled('published'), 2, '2026-05-11 10:01:00.000000');

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 2,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'published',
            'health_check' => '',
            'deleted' => false,
            'version' => 2,
        ],
        schemaVersion: 1,
    );

    seedPublicationEvent($publicationId, new PublicationTitleCorrected('corrected'), 2, '2026-05-11 10:02:00.000000');
    seedPublicationEvent($publicationId, new PublicationHealthChecked('ok'), 2, '2026-05-11 10:03:00.000000');

    $beforeCorrection = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        Binding::pinnedTime(new DateTimeImmutable('2026-05-11 10:01:30.000000', new DateTimeZone('UTC'))),
    ));
    $afterCorrection = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
        Binding::pinnedTime(new DateTimeImmutable('2026-05-11 10:02:30.000000', new DateTimeZone('UTC'))),
    ));
    $afterInternal = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        $publicationId,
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

it('uses a single photon_events read for an empty pinned time cutoff', function (): void {
    $eventQueries = [];

    DB::listen(static function ($query) use (&$eventQueries): void {
        if (str_contains($query->sql, EventStore::TABLE)) {
            $eventQueries[] = $query->sql;
        }
    });

    $resolved = app(ReferenceResolver::class)->resolve(referenceFixture(
        (string) Str::uuid7(),
        'publication',
        (string) Str::uuid7(),
        Binding::pinnedTime(new DateTimeImmutable('1990-01-01T00:00:00Z')),
    ));

    expect($resolved)->toBeNull()
        ->and($eventQueries)->toHaveCount(1);
});
