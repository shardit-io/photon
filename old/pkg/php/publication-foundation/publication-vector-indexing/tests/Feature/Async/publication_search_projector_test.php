<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationPublished;
use Init\PublicationVectorIndexing\Projectors\PublicationSearchProjector;
use Init\PublicationVectorIndexing\Models\PublicationSearchDocument;
use Init\PublicationVectorIndexing\ReadBarriers\PublicationSearchReadBarrier;
use Init\PublicationVectorIndexing\Tests\VectorIndexingTestCase;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

uses(VectorIndexingTestCase::class);

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(PublicationCreated::class);
    $types->register(PublicationDeleted::class);
    $types->register(PublicationPublished::class);

    try {
        app(AsyncProjectorRegistry::class)->register(app(PublicationSearchProjector::class));
    } catch (\LogicException) {
        // already registered by the package provider
    }

    try {
        app(ReadBarrierRegistry::class)->register(app(PublicationSearchReadBarrier::class));
    } catch (\LogicException) {
        // already registered by the package provider
    }
});

it('only creates a public search document after a publication is published', function (): void {
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => true,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $event = new PublicationCreated(
        publicationId: $publicationId,
        entityCode: 'blog',
        slug: 'draft-publication',
        payload: [
            'primary_locale' => 'ru',
            'locales' => [
                'ru' => [
                    'title' => 'Draft publication',
                    'excerpt' => 'Not public yet',
                    'content' => null,
                ],
            ],
        ],
    );

    $store->append($event, PublicationAggregate::TYPE, $publicationId, 0);

    expect(PublicationSearchDocument::query()->find($publicationId))->toBeNull()
        ->and(DB::table('vector_index_syncs')
            ->where('subject_id', $publicationId)
            ->where('operation', VectorIndexSyncOperation::UPSERT->value)
            ->count())->toBe(0);

    $published = new PublicationPublished(
        publicationId: $publicationId,
        payload: [
            'primary_locale' => 'ru',
            'locales' => [
                'ru' => [
                    'title' => 'Published publication',
                    'excerpt' => 'Queued projection',
                    'content' => null,
                ],
            ],
            'published_at' => null,
        ],
    );
    $store->append($published, PublicationAggregate::TYPE, $publicationId, 1);

    $document = PublicationSearchDocument::query()->find($publicationId);

    expect($document)->not->toBeNull()
        ->and($document?->last_event_id)->toBe($published->eventId)
        ->and((int) ($document?->aggregate_version ?? 0))->toBe(2)
        ->and(DB::table('event_outbox')->where('projector', PublicationSearchProjector::class)->whereNotNull('processed_at')->count())->toBe(2)
        ->and(DB::table('vector_index_syncs')
            ->where('subject_id', $publicationId)
            ->where('operation', VectorIndexSyncOperation::UPSERT->value)
            ->count())->toBe(1);
});

it('uses the publication search barrier to synchronously catch up a lagging async surface', function (): void {
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => false,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $event = new PublicationCreated(
        publicationId: $publicationId,
        entityCode: 'blog',
        slug: 'catch-up-search-publication',
        payload: [
            'primary_locale' => 'ru',
            'locales' => [
                'ru' => [
                    'title' => 'Catch up publication',
                    'excerpt' => 'Barrier catch up',
                    'content' => null,
                ],
            ],
        ],
    );
    $published = new PublicationPublished(
        publicationId: $publicationId,
        payload: [
            'primary_locale' => 'ru',
            'locales' => [
                'ru' => [
                    'title' => 'Catch up publication',
                    'excerpt' => 'Barrier catch up',
                    'content' => null,
                ],
            ],
            'published_at' => null,
        ],
    );

    $store->append($event, PublicationAggregate::TYPE, $publicationId, 0);
    $store->append($published, PublicationAggregate::TYPE, $publicationId, 1);

    expect(PublicationSearchDocument::query()->find($publicationId))->toBeNull()
        ->and(DB::table('event_outbox')->whereNotNull('processed_at')->count())->toBe(0);

    /** @var ReadYourWritesGuard $guard */
    $guard = app(ReadYourWritesGuard::class);
    $document = $guard->read(
        surface: 'publication.search',
        subject: ['id' => $publicationId],
        lastRecordedEventId: $published->eventId,
        read: fn (): PublicationSearchDocument => PublicationSearchDocument::query()->findOrFail($publicationId),
    );

    expect($document)->toBeInstanceOf(PublicationSearchDocument::class)
        ->and($document->last_event_id)->toBe($published->eventId)
        ->and(DB::table('event_outbox')->where('projector', PublicationSearchProjector::class)->whereNotNull('processed_at')->count())->toBe(2);
});

it('scopes synchronous catch-up to the requested publication search surface', function (): void {
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => false,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $otherPublicationId = (string) Str::uuid7();
    $requestedPublicationId = (string) Str::uuid7();

    $appendPublication = function (string $publicationId, string $slug, string $title) use ($store): PublicationPublished {
        $created = new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: $slug,
            payload: [
                'primary_locale' => 'ru',
                'locales' => [
                    'ru' => [
                        'title' => $title.' draft',
                        'excerpt' => 'Draft '.$title,
                        'content' => null,
                    ],
                ],
            ],
        );
        $published = new PublicationPublished(
            publicationId: $publicationId,
            payload: [
                'primary_locale' => 'ru',
                'locales' => [
                    'ru' => [
                        'title' => $title,
                        'excerpt' => 'Published '.$title,
                        'content' => null,
                    ],
                ],
                'published_at' => null,
            ],
        );

        $store->append($created, PublicationAggregate::TYPE, $publicationId, 0);
        $store->append($published, PublicationAggregate::TYPE, $publicationId, 1);

        return $published;
    };

    $appendPublication($otherPublicationId, 'other-publication', 'Other publication');
    $requestedPublished = $appendPublication($requestedPublicationId, 'requested-publication', 'Requested publication');

    /** @var ReadYourWritesGuard $guard */
    $guard = app(ReadYourWritesGuard::class);
    $document = $guard->read(
        surface: 'publication.search',
        subject: ['id' => $requestedPublicationId],
        lastRecordedEventId: $requestedPublished->eventId,
        read: fn (): PublicationSearchDocument => PublicationSearchDocument::query()->findOrFail($requestedPublicationId),
    );

    expect($document->getKey())->toBe($requestedPublicationId)
        ->and(PublicationSearchDocument::query()->find($otherPublicationId))->toBeNull()
        ->and(DB::table('event_outbox')
            ->where('projector', PublicationSearchProjector::class)
            ->where('aggregate_id', $otherPublicationId)
            ->whereNotNull('processed_at')
            ->count())->toBe(0);
});
