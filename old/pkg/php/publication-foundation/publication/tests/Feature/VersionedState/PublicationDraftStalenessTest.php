<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Models\Publication;
use Init\Publication\Projectors\PublicationProjector;
use Init\Publication\Support\PublicationCorrectionCache;
use Init\Publication\Support\PublicationPayload;

it('does not mark drafts stale from correction history alone', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'stale-draft',
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Draft edit', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'en' => ['title' => 'Corrected live title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Correct the published title',
            expectedAggregateVersion: 3,
        ));
    });

    $stalePublication = Publication::query()->findOrFail($publicationId);

    expect($stalePublication->draft_stale_since)->toBeNull()
        ->and($stalePublication->draft_base_event_id)->toBe($publishedEventId);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Draft edit v2', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 3,
        ));
    });

    $afterDraftSave = Publication::query()->findOrFail($publicationId);

    expect($afterDraftSave->draft_stale_since)->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 4,
        ));
    });

    $published = Publication::query()->findOrFail($publicationId);

    expect($published->draft_stale_since)->toBeNull()
        ->and($published->draft_base_event_id)->toBeNull()
        ->and($published->draft_payload)->toBeNull();
});

it('rebuilds the publication projection identically during replay', function () {
    $publicationId = correctedDraftPublicationFixture();

    $forward = capturePublicationProjectionState($publicationId);

    DB::table('publication_translations')->truncate();
    DB::table('publications')->truncate();

    app(ReplayContext::class)->replaying(function () use ($publicationId): void {
        app(PublicationProjector::class)->project(
            app(EventStore::class)->loadStream(PublicationAggregate::TYPE, $publicationId),
        );
    });

    expect(capturePublicationProjectionState($publicationId))->toBe($forward)
        ->and(DB::table('publication_entity_scopes')->where('publication_id', $publicationId)->value('entity_code'))->toBe('blog');
});

it('replays long publication streams with one event-store read and a reusable snapshot', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $snapshots = app(SnapshotStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'long-replay',
            payload: draftStalenessPayload([
                'en' => ['title' => 'Start', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < 122; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => [
                        'title' => 'Draft '.$version,
                        'excerpt' => null,
                        'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'attrs' => ['v' => $version]]]],
                    ],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    $snapshot = $snapshots->loadLatestValid(PublicationAggregate::TYPE, $publicationId);

    expect($snapshot)->not->toBeNull()
        ->and($snapshot?->atAggregateVersion)->toBe(100);

    DB::table('publication_translations')->truncate();
    DB::table('publications')->truncate();

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(ReplayContext::class)->replaying(function () use ($publicationId): void {
        app(PublicationProjector::class)->project(
            app(EventStore::class)->loadStream(PublicationAggregate::TYPE, $publicationId),
        );
    });

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $eventStoreReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'photon_events'))
        ->count();
    $publicationWrites = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publications')
            && ! str_contains((string) $query['query'], 'publication_translations')
            && ! str_contains((string) $query['query'], 'publication_entity_scopes')
            && ! str_contains(strtolower((string) $query['query']), 'select'))
        ->count();
    $translationWrites = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publication_translations')
            && ! str_contains(strtolower((string) $query['query']), 'select'))
        ->count();
    $scopeWrites = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publication_entity_scopes')
            && ! str_contains(strtolower((string) $query['query']), 'select'))
        ->count();

    expect($eventStoreReads)->toBe(1)
        ->and($publicationWrites)->toBe(1)
        ->and($translationWrites)->toBe(1)
        ->and($scopeWrites)->toBe(1)
        ->and(Publication::query()->findOrFail($publicationId)->draft_payload['locales']['en']['title'])->toBe('Draft 121');
});

it('corrects a long publication stream with bounded event-store reads on the correction path', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);
    $snapshots = app(SnapshotStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'long-correction',
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < 122; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    $snapshot = $snapshots->loadLatestValid(PublicationAggregate::TYPE, $publicationId);

    expect($snapshot)->not->toBeNull()
        ->and($snapshot?->atAggregateVersion)->toBe(100);

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    DB::flushQueryLog();
    DB::enableQueryLog();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'en' => ['title' => 'Corrected live', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Correct the published snapshot',
            expectedAggregateVersion: 122,
        ));
    });

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $eventStoreReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'photon_events'))
        ->count();
    $snapshotReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'aggregate_snapshots'))
        ->count();

    expect($snapshotReads)->toBe(1)
        ->and($eventStoreReads)->toBeLessThanOrEqual(5)
        ->and(Publication::query()->findOrFail($publicationId)->current_payload['locales']['en']['title'])->toBe('Corrected live');
});

it('replays cache-missed corrections for pre-snapshot targets through a semantically correct fallback', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $snapshots = app(SnapshotStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'correction-replay-cache-miss',
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < 122; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    $snapshot = $snapshots->loadLatestValid(PublicationAggregate::TYPE, $publicationId);

    expect($snapshot)->not->toBeNull()
        ->and($snapshot?->atAggregateVersion)->toBe(100);

    $publishedEventId = DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->where('event_type', PublicationPublished::class)
        ->orderBy('aggregate_version')
        ->value('event_id');

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'en' => ['title' => 'Corrected live by replay', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Replay the published correction',
            expectedAggregateVersion: 122,
        ));
    });

    DB::table('publication_translations')->truncate();
    DB::table('publications')->truncate();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $correctionEvent = collect(app(EventStore::class)->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationCorrected);

    expect($correctionEvent)->not->toBeNull();

    app(ReplayContext::class)->replaying(function () use ($correctionEvent): void {
        app(ProjectorContext::class)->applying(function () use ($correctionEvent): void {
            app(PublicationProjector::class)->on($correctionEvent);
        });
    });

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $snapshotReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'aggregate_snapshots'))
        ->count();
    $eventStoreReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'photon_events'))
        ->count();

    expect($snapshotReads)->toBeGreaterThanOrEqual(1)
        ->and($eventStoreReads)->toBeGreaterThanOrEqual(2)
        ->and(Publication::query()->findOrFail($publicationId)->current_payload['locales']['en']['title'])->toBe('Corrected live by replay')
        ->and(Publication::query()->findOrFail($publicationId)->draft_payload['locales']['en']['title'])->toBe('Draft 121');
});

it('streams pre-snapshot correction previews without replaying the whole history twice', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);
    $snapshots = app(SnapshotStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'single-pass-preview',
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < 122; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    expect($snapshots->loadLatestValid(PublicationAggregate::TYPE, $publicationId)?->atAggregateVersion)->toBe(100);

    $publishedEvent = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationPublished);

    expect($publishedEvent)->not->toBeNull();

    $preview = PublicationAggregate::previewCorrectionFromHistory(
        $store->loadStream(PublicationAggregate::TYPE, $publicationId),
        new PublicationCorrected(
            publicationId: $publicationId,
            correctedEventId: $publishedEvent->eventId,
            correctedEventType: PublicationPublished::class,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'en' => ['title' => 'Corrected in preview', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Preview the published correction',
        ),
    );

    expect($preview->currentPayload()['locales']['en']['title'])->toBe('Corrected in preview')
        ->and($preview->draftPayload()['locales']['en']['title'])->toBe('Draft 121')
        ->and($preview->draftStaleSince())->not->toBeNull();
});

it('archives locale-heavy publications without rewriting unchanged translation rows', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'archive-locales',
            payload: draftStalenessPayload(localeFanoutTranslations(12, 'Archive')),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new ArchivePublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
    });

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $translationWrites = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publication_translations')
            && ! str_contains(strtolower((string) $query['query']), 'select'))
        ->count();
    $translationReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publication_translations')
            && str_contains(strtolower((string) $query['query']), 'select'))
        ->count();

    expect($translationWrites)->toBe(0)
        ->and($translationReads)->toBe(0)
        ->and(DB::table('publication_translations')->where('publication_id', $publicationId)->count())->toBe(12);
});

it('syncs locale fan-out with bounded translation statements per mutation', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'locale-fanout',
            payload: draftStalenessPayload(localeFanoutTranslations(12, 'Original')),
            expectedAggregateVersion: 0,
        ));
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftStalenessPayload(localeFanoutTranslations(10, 'Updated')),
            expectedAggregateVersion: 1,
        ));
    });

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $translationStatements = collect($queries)
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'publication_translations'))
        ->count();

    expect($translationStatements)->toBeLessThanOrEqual(3)
        ->and(DB::table('publication_translations')->where('publication_id', $publicationId)->count())->toBe(12)
        ->and(Publication::query()->findOrFail($publicationId)->draft_payload['locales']['loc10']['title'])->toBe('Updated 10');
});

it('replays large publication aggregates with sub-quadratic wall-clock growth', function () {
    $small = benchmarkPublicationAggregateReplay(publicationReplayEvents(200), 5);
    $large = benchmarkPublicationAggregateReplay(publicationReplayEvents(800), 5);

    expect($large)->toBeLessThan($small * 6.0);
});

it('dispatches warmed long-history publication corrections with bounded wall-clock growth', function () {
    $small = benchmarkPublicationCorrectionDispatch(80, 5);
    $large = benchmarkPublicationCorrectionDispatch(240, 5);

    expect($large)->toBeLessThan($small * 6.0);
});

it('dispatches warmed pre-snapshot publication corrections with bounded wall-clock growth', function () {
    $small = benchmarkPublicationCorrectionDispatch(160, 5);
    $large = benchmarkPublicationCorrectionDispatch(320, 5);

    expect($large)->toBeLessThan($small * 4.5);
});

it('replays cache-missed publication corrections with bounded wall-clock growth', function () {
    $small = benchmarkPublicationCorrectionReplayFallback(80, 5);
    $large = benchmarkPublicationCorrectionReplayFallback(240, 5);

    expect($large)->toBeLessThan($small * 6.0);
});

/**
 * @param  array<string, array{title: string, excerpt: ?string, content: mixed}>  $locales
 * @return array<string, mixed>
 */
function draftStalenessPayload(array $locales): array
{
    return PublicationPayload::normalize([
        'locales' => $locales,
    ]);
}

/**
 * @return array<string, array{title: string, excerpt: ?string, content: mixed}>
 */
function localeFanoutTranslations(int $count, string $titlePrefix): array
{
    $translations = [];

    for ($index = 1; $index <= $count; $index++) {
        $locale = sprintf('loc%02d', $index);
        $translations[$locale] = [
            'title' => $titlePrefix.' '.$index,
            'excerpt' => 'Excerpt '.$index,
            'content' => [
                'type' => 'doc',
                'content' => [['type' => 'paragraph', 'attrs' => ['locale' => $locale]]],
            ],
        ];
    }

    return $translations;
}

function correctedDraftPublicationFixture(): string
{
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'replay-check',
            payload: draftStalenessPayload([
                'ru' => ['title' => 'Исходный', 'excerpt' => 'Кратко', 'content' => ['type' => 'doc', 'content' => []]],
                'en' => ['title' => 'Original', 'excerpt' => 'Short', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftStalenessPayload([
                'ru' => ['title' => 'Черновик', 'excerpt' => 'Кратко', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]]],
                'en' => ['title' => 'Draft', 'excerpt' => 'Short', 'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]]],
            ]),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationPublished)
        ?->eventId;

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'ru' => ['title' => 'Исправленный live', 'excerpt' => 'Кратко', 'content' => ['type' => 'doc', 'content' => []]],
                    'en' => ['title' => 'Corrected live', 'excerpt' => 'Short', 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Correct the replay fixture publication',
            expectedAggregateVersion: 3,
        ));
    });

    return $publicationId;
}

/**
 * @return array{publication: array<string, mixed>, translations: array<int, array<string, mixed>>}
 */
function capturePublicationProjectionState(string $publicationId): array
{
    $publication = DB::table('publications')
        ->where('id', $publicationId)
        ->first();

    $translations = DB::table('publication_translations')
        ->where('publication_id', $publicationId)
        ->orderBy('locale')
        ->get();

    return [
        'publication' => [
            'entity_code' => $publication->entity_code,
            'slug' => $publication->slug,
            'title' => $publication->title,
            'content' => $publication->content,
            'status' => $publication->status,
            'current_payload' => $publication->current_payload,
            'draft_payload' => $publication->draft_payload,
            'current_aggregate_version' => $publication->current_aggregate_version,
            'draft_aggregate_version' => $publication->draft_aggregate_version,
            'draft_base_event_id' => $publication->draft_base_event_id,
            'draft_stale_since' => $publication->draft_stale_since,
            'schema_version' => $publication->schema_version,
            'meta' => $publication->meta,
            'published_at' => $publication->published_at,
            'created_at' => $publication->created_at,
            'updated_at' => $publication->updated_at,
            'archived_at' => $publication->archived_at,
        ],
        'translations' => $translations->map(fn (object $row): array => [
            'locale' => $row->locale,
            'title' => $row->title,
            'excerpt' => $row->excerpt,
            'content' => $row->content,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->all(),
    ];
}

/**
 * @return list<object>
 */
function publicationReplayEvents(int $draftCount): array
{
    $publicationId = (string) Str::uuid7();
    $events = [
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'benchmark-'.$draftCount,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Start', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ),
        new PublicationPublished(
            publicationId: $publicationId,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Published', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ),
    ];

    for ($version = 0; $version < $draftCount; $version++) {
        $events[] = new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'benchmark-'.$draftCount,
            payload: draftStalenessPayload([
                'en' => [
                    'title' => 'Draft '.$version,
                    'excerpt' => null,
                    'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'attrs' => ['v' => $version]]]],
                ],
            ]),
        );
    }

    return $events;
}

/**
 * @param  iterable<object>  $events
 */
function benchmarkPublicationAggregateReplay(iterable $events, int $iterations): float
{
    $events = is_array($events) ? $events : iterator_to_array($events, false);
    PublicationAggregate::reconstitute($events);
    $durations = [];

    for ($iteration = 0; $iteration < $iterations; $iteration++) {
        $startedAt = hrtime(true);

        for ($run = 0; $run < 3; $run++) {
            PublicationAggregate::reconstitute($events);
        }

        $durations[] = (hrtime(true) - $startedAt) / 1_000_000;
    }

    sort($durations);

    return $durations[intdiv(count($durations), 2)];
}

function benchmarkPublicationCorrectionDispatch(int $draftCount, int $iterations): float
{
    $fixtures = [];

    for ($iteration = 0; $iteration <= $iterations; $iteration++) {
        $fixtures[] = preparePublicationCorrectionBenchmarkFixture($draftCount);
    }

    $durations = [];

    foreach ($fixtures as $iteration => $fixture) {
        ['publication_id' => $publicationId, 'published_event_id' => $publishedEventId] = $fixture;
        $startedAt = hrtime(true);

        withPublicationMutationAccess(function () use ($draftCount, $publicationId, $publishedEventId): void {
            app(CommandBus::class)->dispatch(new CorrectPublicationEvent(
                aggregateId: $publicationId,
                correctedEventId: $publishedEventId,
                replacementPayload: [
                    'payload' => draftStalenessPayload([
                        'en' => ['title' => 'Corrected '.$draftCount, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                    ]),
                ],
                reason: 'Benchmark correction dispatch',
                expectedAggregateVersion: $draftCount + 2,
            ));
        });

        if ($iteration === 0) {
            continue;
        }

        $durations[] = (hrtime(true) - $startedAt) / 1_000_000;
    }

    sort($durations);

    return $durations[intdiv(count($durations), 2)];
}

function benchmarkPublicationCorrectionReplayFallback(int $draftCount, int $iterations): float
{
    $fixtures = [];

    for ($iteration = 0; $iteration <= $iterations; $iteration++) {
        $fixtures[] = preparePublicationCorrectionReplayFixture($draftCount);
    }

    $durations = [];

    foreach ($fixtures as $iteration => $fixture) {
        ['publication_id' => $publicationId, 'correction_event' => $correctionEvent] = $fixture;

        app(PublicationCorrectionCache::class)->pull($correctionEvent->eventId);

        $startedAt = hrtime(true);

        app(ReplayContext::class)->replaying(function () use ($correctionEvent): void {
            app(ProjectorContext::class)->applying(function () use ($correctionEvent): void {
                app(PublicationProjector::class)->on($correctionEvent);
            });
        });

        if ($iteration === 0) {
            continue;
        }

        $durations[] = (hrtime(true) - $startedAt) / 1_000_000;

        $publication = Publication::query()->findOrFail($publicationId);

        expect($publication->current_payload['locales']['en']['title'])->toBe('Corrected '.$draftCount)
            ->and($publication->draft_payload['locales']['en']['title'])->toBe('Draft '.($draftCount + 1));
    }

    sort($durations);

    return $durations[intdiv(count($durations), 2)];
}

/**
 * @return array{publication_id: string, published_event_id: string}
 */
function preparePublicationCorrectionBenchmarkFixture(int $draftCount): array
{
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftCount): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'correction-benchmark-'.$draftCount.'-'.$publicationId,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < $draftCount + 2; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    return [
        'publication_id' => $publicationId,
        'published_event_id' => $publishedEventId,
    ];
}

/**
 * @return array{publication_id: string, correction_event: PublicationCorrected}
 */
function preparePublicationCorrectionReplayFixture(int $draftCount): array
{
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftCount): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'correction-replay-benchmark-'.$draftCount.'-'.$publicationId,
            payload: draftStalenessPayload([
                'en' => ['title' => 'Original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));

        for ($version = 2; $version < $draftCount + 2; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftStalenessPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
            ));
        }
    });

    $publishedEventId = DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->where('event_type', PublicationPublished::class)
        ->orderBy('aggregate_version')
        ->value('event_id');

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId, $draftCount): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => draftStalenessPayload([
                    'en' => ['title' => 'Corrected '.$draftCount, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Benchmark replay fallback correction',
            expectedAggregateVersion: $draftCount + 2,
        ));
    });

    DB::table('publication_translations')->truncate();
    DB::table('publications')->truncate();

    $correctionEvent = collect(app(EventStore::class)->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn ($event) => $event instanceof PublicationCorrected);

    expect($correctionEvent)->toBeInstanceOf(PublicationCorrected::class);

    return [
        'publication_id' => $publicationId,
        'correction_event' => $correctionEvent,
    ];
}
