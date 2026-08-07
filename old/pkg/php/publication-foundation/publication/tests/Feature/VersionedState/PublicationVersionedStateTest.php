<?php

use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Filament\Audit\CorrectionChainView;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\DiscardPublicationDraft;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Commands\RestoreFromRevision;
use Init\Publication\Commands\RestorePublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftDiscarded;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Filament\Actions\Archive as ArchiveAction;
use Init\Publication\Filament\Actions\Correct as CorrectAction;
use Init\Publication\Filament\Actions\DiscardDraft as DiscardDraftAction;
use Init\Publication\Filament\Actions\PublishDraft as PublishDraftAction;
use Init\Publication\Filament\Actions\Restore as RestoreAction;
use Init\Publication\Filament\Cluster\Resources\Publications\GeneratedPublicationResourceRegistry;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\CreatePublication as CreatePublicationPage;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication as EditPublicationPage;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\ListPublications;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Filament\Conflict\PublicationConflictPresenter;
use Init\Publication\Filament\PublicationResource as PublicPublicationResourceAlias;
use Init\Publication\Models\Publication;
use Init\Publication\Models\PublicationTranslation;
use Init\Publication\Projectors\PublicationProjector;
use Init\Publication\Releases\PublicationMergeSurfaceProvider;
use Init\Publication\Support\PublicationCorrectionCache;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;

it('projects the publication lifecycle through the command bus', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'pilot-publication',
            payload: draftPayload([
                'ru' => ['title' => 'Черновик', 'excerpt' => 'Коротко', 'content' => ['type' => 'doc', 'content' => []]],
                'en' => ['title' => 'Draft', 'excerpt' => 'Short', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'ru' => ['title' => 'Новый черновик', 'excerpt' => 'Коротко', 'content' => ['type' => 'doc', 'content' => []]],
                'en' => ['title' => 'Updated draft', 'excerpt' => 'Short', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
        $bus->dispatch(new ArchivePublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 3,
        ));
        $bus->dispatch(new RestorePublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 4,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $projectedRow = DB::table('publications')
        ->where('id', $publicationId)
        ->first(['title', 'content']);

    expect($publication->slug)->toBe('pilot-publication')
        ->and($publication->status->value)->toBe('published')
        ->and($publication->current_aggregate_version)->toBe(5)
        ->and($publication->draft_aggregate_version)->toBeNull()
        ->and($projectedRow?->title)->toBe('Новый черновик')
        ->and(json_decode((string) $projectedRow?->content, true))->toBe(['type' => 'doc', 'content' => []])
        ->and($publication->current_payload['locales']['en']['title'])->toBe('Updated draft')
        ->and($publication->translate('ru')?->title)->toBe('Новый черновик')
        ->and($publication->archived_at)->toBeNull();
});

it('applies correction events without consuming the next expected aggregate version', function () {
    $publicationId = createDraftPublicationFixture(slug: 'correct-me', title: 'Original');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Wrong title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
    });

    $draftSavedEventId = publicationEventId($publicationId, PublicationDraftSaved::class);

    expect($draftSavedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftSavedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $draftSavedEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Correct title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Correct the draft title',
            expectedAggregateVersion: 2,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $events = DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->orderBy('recorded_at')
        ->get(['event_type', 'aggregate_version']);

    expect($publication->translate('en')?->title)->toBe('Correct title')
        ->and($publication->current_aggregate_version)->toBe(3)
        ->and($events->pluck('aggregate_version')->all())->toBe([1, 2, 2, 3])
        ->and($events->pluck('event_type')->all())->toContain(PublicationCorrected::class);
});

it('guards the projection model from direct writes outside projector scope', function () {
    $publicationId = publishFixturePublication();
    $publication = Publication::query()->findOrFail($publicationId);
    $publication->slug = 'forbidden-write';

    expect(fn () => $publication->save())->toThrow(ProjectionWriteForbiddenException::class);
});

it('guards publication translations from direct writes outside projector scope', function () {
    $publicationId = publishFixturePublication();
    $translation = PublicationTranslation::query()
        ->where('publication_id', $publicationId)
        ->where('locale', 'en')
        ->firstOrFail();

    expect(fn () => PublicationTranslation::query()->create([
        'publication_id' => $publicationId,
        'locale' => 'fr',
        'title' => 'Forbidden',
        'excerpt' => null,
        'content' => ['type' => 'doc', 'content' => []],
    ]))->toThrow(ProjectionWriteForbiddenException::class);

    $translation->title = 'Mutated directly';

    expect(fn () => $translation->save())->toThrow(ProjectionWriteForbiddenException::class)
        ->and(fn () => $translation->delete())->toThrow(ProjectionWriteForbiddenException::class);
});

it('rejects duplicate slugs within the same publication entity at the command boundary', function () {
    createDraftPublicationFixture(slug: 'duplicate-slug', title: 'First');
    $bus = app(CommandBus::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CreatePublication(
        aggregateId: (string) Str::uuid7(),
        entityCode: 'blog',
        slug: 'duplicate-slug',
        payload: draftPayload([
            'en' => ['title' => 'Second', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
        expectedAggregateVersion: 0,
    ))))->toThrow(LogicException::class, 'Publication slug [duplicate-slug] is already used for entity [blog].');
});

it('does not reserve a live slug for a publication created only inside a release', function () {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $previewPublicationId = (string) Str::uuid7();
    $livePublicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    $user = publicationRequestActor('release-only-user', 'Release Only User');

    $store->append(
        Release::create('Slug isolation release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );
    $store->append(
        new PublicationCreated(
            publicationId: $previewPublicationId,
            entityCode: 'blog',
            slug: 'release-only-slug',
            payload: draftPayload([
                'en' => ['title' => 'Release only', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ),
        PublicationAggregate::TYPE,
        $previewPublicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    withPublicationMutationAccess(function () use ($bus, $livePublicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $livePublicationId,
            entityCode: 'blog',
            slug: 'release-only-slug',
            payload: draftPayload([
                'en' => ['title' => 'Live publication', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    $visibleSlugs = withPublicationRequestMutationAuthorizer(
        fn () => PublicationResource::getEloquentQuery()->pluck('slug')->all(),
        static fn (string $documentKey): bool => $documentKey === 'publications.blog',
        $user,
    );

    expect(Publication::query()->find($previewPublicationId))->toBeNull()
        ->and(Publication::query()->withReleasePlaceholders()->findOrFail($previewPublicationId)->slug)->toBe('__release_preview__:'.$previewPublicationId)
        ->and(Publication::query()->findOrFail($livePublicationId)->slug)->toBe('release-only-slug')
        ->and($visibleSlugs)->toContain('release-only-slug')
        ->and($visibleSlugs)->not->toContain('__release_preview__:'.$previewPublicationId);
});

it('does not let a release-created preview row grant live draft authorization', function () {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(
        Release::create('Authorization isolation release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );
    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'authorization-preview',
            payload: draftPayload([
                'en' => ['title' => 'Authorization preview', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: draftPayload([
            'en' => ['title' => 'Should stay unauthorized', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
        expectedAggregateVersion: 0,
        slug: 'authorization-preview',
    ))))->toThrow(AuthorizationException::class, 'You are not allowed to manage publications.');
});

it('rejects draft payloads with missing localized titles before projection writes', function () {
    $bus = app(CommandBus::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CreatePublication(
        aggregateId: (string) Str::uuid7(),
        entityCode: 'blog',
        slug: 'missing-title',
        payload: draftPayload([
            'en' => ['title' => null, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
        expectedAggregateVersion: 0,
    ))))->toThrow(LogicException::class, 'Publication payload requires a non-empty title for locale [en].');
});

it('replays created-event corrections into entity and slug projection fields', function () {
    $publicationId = createDraftPublicationFixture(slug: 'original-slug', title: 'Original');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($publicationId, PublicationCreated::class);

    expect($createdEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $createdEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $createdEventId,
            replacementPayload: [
                'entity_code' => 'news',
                'slug' => 'corrected-slug',
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Move the publication into the news entity',
            expectedAggregateVersion: 1,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);

    expect($publication->entity_code)->toBe('news')
        ->and($publication->slug)->toBe('corrected-slug')
        ->and($publication->title)->toBe('Corrected')
        ->and($publication->current_aggregate_version)->toBe(1);
});

it('rejects created-event entity corrections when the caller only has the old entity scope', function () {
    $publicationId = createDraftPublicationFixture(slug: 'entity-scope-old-only', title: 'Original');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($publicationId, PublicationCreated::class);
    $before = publicationEventCount($publicationId);

    expect($createdEventId)->not->toBeNull();

    expect(fn () => withPublicationRequestMutationAuthorizer(
        fn () => $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $createdEventId,
            replacementPayload: [
                'entity_code' => 'news',
                'slug' => 'entity-scope-news',
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected News', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Reclassify the entity',
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications.blog',
        publicationRequestActor(id: 'old-only', name: 'Old Scope Only', email: 'old-only@example.test'),
    ))->toThrow(AuthorizationException::class);

    expect(publicationEventCount($publicationId))->toBe($before)
        ->and(Publication::query()->findOrFail($publicationId)->entity_code)->toBe('blog');
});

it('requires the corrected entity scope for later publication mutations after an entity-changing correction', function () {
    $publicationId = createDraftPublicationFixture(slug: 'entity-scope-followup', title: 'Original');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($publicationId, PublicationCreated::class);

    expect($createdEventId)->not->toBeNull();

    withPublicationRequestMutationAuthorizer(
        fn () => $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $createdEventId,
            replacementPayload: [
                'entity_code' => 'news',
                'slug' => 'entity-scope-followup-news',
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected News', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Reclassify before the follow-up edit',
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => in_array($documentKey, ['publications.blog', 'publications.news'], true),
        publicationRequestActor(id: 'both-scopes', name: 'Both Scopes', email: 'both@example.test'),
    );

    $before = publicationEventCount($publicationId);

    expect(fn () => withPublicationRequestMutationAuthorizer(
        fn () => $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Blocked Old Scope Draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications.blog',
        publicationRequestActor(id: 'old-scope-followup', name: 'Old Scope Followup', email: 'old-followup@example.test'),
    ))->toThrow(AuthorizationException::class);

    withPublicationRequestMutationAuthorizer(
        fn () => $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Allowed New Scope Draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications.news',
        publicationRequestActor(id: 'new-scope-followup', name: 'New Scope Followup', email: 'new-followup@example.test'),
    );

    $publication = Publication::query()->findOrFail($publicationId);

    expect(publicationEventCount($publicationId))->toBe($before + 1)
        ->and($publication->entity_code)->toBe('news')
        ->and($publication->draft_payload['locales']['en']['title'])->toBe('Allowed New Scope Draft');
});

it('invalidates publication snapshots when a correction targets an earlier event version', function () {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $snapshots = app(SnapshotStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'snapshot-target',
            payload: draftPayload([
                'en' => ['title' => 'Version 1', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Wrong draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
    });

    $draftSavedEventId = publicationEventId($publicationId, PublicationDraftSaved::class);
    $stream = iterator_to_array(app(EventStore::class)->loadStream(PublicationAggregate::TYPE, $publicationId), false);

    expect($draftSavedEventId)->not->toBeNull();

    $snapshots->save(
        PublicationAggregate::TYPE,
        $publicationId,
        1,
        PublicationAggregate::reconstitute(array_slice($stream, 0, 1))->toSnapshotPayload(),
        PublicationAggregate::snapshotSchemaVersion(),
    );
    $snapshots->save(
        PublicationAggregate::TYPE,
        $publicationId,
        2,
        PublicationAggregate::reconstitute(array_slice($stream, 0, 2))->toSnapshotPayload(),
        PublicationAggregate::snapshotSchemaVersion(),
    );
    $snapshots->save(
        PublicationAggregate::TYPE,
        $publicationId,
        3,
        PublicationAggregate::reconstitute(array_slice($stream, 0, 3))->toSnapshotPayload(),
        PublicationAggregate::snapshotSchemaVersion(),
    );

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftSavedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $draftSavedEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Fix the bad draft content',
            expectedAggregateVersion: 3,
        ));
    });

    $latestSnapshot = $snapshots->loadLatestValid(PublicationAggregate::TYPE, $publicationId);
    $invalidatedCount = DB::table('aggregate_snapshots')
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->whereNotNull('invalidated_at')
        ->count();

    expect($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot->atAggregateVersion)->toBe(1)
        ->and($invalidatedCount)->toBe(2);
});

it('rejects corrections that would introduce an unknown publication entity code', function () {
    $publicationId = createDraftPublicationFixture(slug: 'entity-check', title: 'Entity check');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($publicationId, PublicationCreated::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CorrectPublicationEvent(
        aggregateId: $publicationId,
        correctedEventId: $createdEventId,
        replacementPayload: ['entity_code' => 'unknown'],
        reason: 'Probe invalid entity handling',
        expectedAggregateVersion: 1,
    ))))->toThrow(LogicException::class, 'Unknown publication entity code [unknown].');
});

it('rejects corrections that would collide on scoped slugs', function () {
    $firstPublicationId = createDraftPublicationFixture(slug: 'first-slug', title: 'First');
    $secondPublicationId = createDraftPublicationFixture(slug: 'second-slug', title: 'Second');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($secondPublicationId, PublicationCreated::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CorrectPublicationEvent(
        aggregateId: $secondPublicationId,
        correctedEventId: $createdEventId,
        replacementPayload: ['slug' => 'first-slug'],
        reason: 'Probe slug collision handling',
        expectedAggregateVersion: 1,
    ))))->toThrow(LogicException::class, 'Publication slug [first-slug] is already used for entity [blog].');
});

it('rejects corrections that would erase a localized title before projector sync', function () {
    $publicationId = createDraftPublicationFixture(slug: 'title-correction-check', title: 'Original');
    $bus = app(CommandBus::class);
    $createdEventId = publicationEventId($publicationId, PublicationCreated::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CorrectPublicationEvent(
        aggregateId: $publicationId,
        correctedEventId: $createdEventId,
        replacementPayload: [
            'payload' => draftPayload([
                'en' => ['title' => null, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ],
        reason: 'Probe missing title validation',
        expectedAggregateVersion: 1,
    ))))->toThrow(LogicException::class, 'Publication payload requires a non-empty title for locale [en].');
});

it('rejects forged corrections that target archive lifecycle events', function () {
    $publicationId = archiveFixturePublication('archive-correction-probe');
    $bus = app(CommandBus::class);
    $archivedEventId = publicationEventId($publicationId, PublicationArchived::class);

    expect($archivedEventId)->not->toBeNull()
        ->and(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $archivedEventId,
            replacementPayload: ['published_at' => '2026-05-14T10:00:00+00:00'],
            reason: 'Probe correction target restriction',
            expectedAggregateVersion: 3,
        ))))->toThrow(LogicException::class, 'Publication correction targets must be one of: PublicationCreated, PublicationDraftSaved, PublicationPublished.');
});

it('caches correctable publication event lookups across repeated correction searches', function () {
    $publicationId = createDraftPublicationFixture(slug: 'cached-correctables', title: 'Cache me');
    $query = app(PublicationEventQuery::class);

    withPublicationMutationAccess(function () use ($publicationId): void {
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Cached draft', 'excerpt' => 'Search once', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
        app(CommandBus::class)->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    $first = $query->correctableEvents($publicationId);
    $second = $query->correctableEvents($publicationId);

    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(static fn (string $sql): bool => str_contains($sql, EventStore::TABLE));

    expect($first)->toHaveCount(3)
        ->and($second)->toHaveCount(3)
        ->and($queries)->toHaveCount(1);
});

it('caps correctable publication event lookups to the latest fifty rows at query time', function () {
    $publicationId = createDraftPublicationFixture(slug: 'bounded-correctables', title: 'Bounded');
    $bus = app(CommandBus::class);
    $query = app(PublicationEventQuery::class);

    withPublicationMutationAccess(function () use ($publicationId, $bus): void {
        foreach (range(1, 60) as $index) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftPayload([
                    'en' => [
                        'title' => 'Bounded draft '.$index,
                        'excerpt' => 'Excerpt '.$index,
                        'content' => ['type' => 'doc', 'content' => []],
                    ],
                ]),
                expectedAggregateVersion: $index,
            ));
        }
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    $rows = $query->correctableEvents($publicationId);
    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(static fn (string $sql): bool => str_contains($sql, EventStore::TABLE));

    expect($rows)->toHaveCount(50)
        ->and((int) $rows[0]->aggregate_version)->toBe(61)
        ->and((int) $rows[array_key_last($rows)]->aggregate_version)->toBe(12)
        ->and($queries)->toHaveCount(1)
        ->and((string) $queries->first())->toContain('limit');
});

it('requires explicit aggregate versions for publication commands', function () {
    expect(fn () => new CreatePublication(
        aggregateId: (string) Str::uuid7(),
        entityCode: 'blog',
        slug: 'missing-version',
        payload: draftPayload([
            'en' => ['title' => 'Missing', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
        expectedAggregateVersion: null,
    ))->toThrow(TypeError::class);

    expect(fn () => new SavePublicationDraft(
        aggregateId: (string) Str::uuid7(),
        payload: draftPayload([
            'en' => ['title' => 'Missing', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
        expectedAggregateVersion: null,
    ))->toThrow(TypeError::class);
});

it('rejects stale aggregate versions without changing the projection', function () {
    $publicationId = createDraftPublicationFixture(slug: 'stale-version', title: 'Original draft');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Fresh draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
    });

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ))))->toThrow(ConcurrencyException::class);

    $publication = Publication::query()->findOrFail($publicationId);

    expect($publication->status->value)->toBe('draft')
        ->and($publication->current_aggregate_version)->toBe(2)
        ->and($publication->draft_payload['locales']['en']['title'])->toBe('Fresh draft')
        ->and($publication->current_payload)->toBeNull()
        ->and($publication->title)->toBe('Fresh draft');
});

it('requires an explicit restore before an archived publication can be published again', function () {
    $publicationId = archiveFixturePublication();
    $bus = app(CommandBus::class);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 3,
    ))))->toThrow(LogicException::class, 'Cannot publish archived publication ['.$publicationId.'] without restoring it first.');

    $publication = Publication::query()->findOrFail($publicationId);

    expect($publication->status->value)->toBe('archived')
        ->and($publication->current_aggregate_version)->toBe(3)
        ->and($publication->archived_at)->not->toBeNull();
});

it('restores a draft revision as a new draft event with restore provenance', function () {
    $publicationId = createDraftPublicationFixture(slug: 'draft-restore-original', title: 'Original draft');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Restore target draft', 'excerpt' => 'Restore target excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'draft-restore-target',
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Edited before publish', 'excerpt' => 'Edited excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
            slug: 'draft-restore-edited',
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 3,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Pending draft', 'excerpt' => 'Pending excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 4,
            slug: 'draft-restore-pending',
        ));
    });

    $draftRevisionId = publicationEventId($publicationId, PublicationDraftSaved::class);

    expect($draftRevisionId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftRevisionId): void {
        $bus->dispatch(new RestoreFromRevision(
            aggregateId: $publicationId,
            revisionEventId: (string) $draftRevisionId,
            expectedAggregateVersion: 5,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $row = latestPublicationEventRow($publicationId);
    $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($row->event_type)->toBe(PublicationDraftSaved::class)
        ->and($metadata['restored_from'] ?? null)->toBe($draftRevisionId)
        ->and($publication->slug)->toBe('draft-restore-target')
        ->and($publication->status->value)->toBe('published')
        ->and($publication->current_payload['locales']['en']['title'])->toBe('Edited before publish')
        ->and($publication->draft_payload['locales']['en']['title'])->toBe('Restore target draft')
        ->and($publication->draft_payload['locales']['en']['excerpt'])->toBe('Restore target excerpt')
        ->and($publication->current_aggregate_version)->toBe(4)
        ->and($publication->draft_aggregate_version)->toBe(6);
});

it('restores a published revision slug and payload through restore from revision', function () {
    $publicationId = createDraftPublicationFixture(slug: 'published-restore-original', title: 'Original draft');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Published title', 'excerpt' => 'Published excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'published-restore-slug',
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Pending rename', 'excerpt' => 'Pending excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 3,
            slug: 'published-restore-pending',
        ));
    });

    $publishedRevisionId = publicationEventId($publicationId, PublicationPublished::class);

    expect($publishedRevisionId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedRevisionId): void {
        $bus->dispatch(new RestoreFromRevision(
            aggregateId: $publicationId,
            revisionEventId: (string) $publishedRevisionId,
            expectedAggregateVersion: 4,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $row = latestPublicationEventRow($publicationId);
    $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($row->event_type)->toBe(PublicationPublished::class)
        ->and($metadata['restored_from'] ?? null)->toBe($publishedRevisionId)
        ->and($publication->slug)->toBe('published-restore-slug')
        ->and($publication->status->value)->toBe('published')
        ->and($publication->current_payload['locales']['en']['title'])->toBe('Published title')
        ->and($publication->current_payload['slug'] ?? null)->toBe('published-restore-slug')
        ->and($publication->draft_payload)->toBeNull();
});

it('rejects restoring a published revision when another publication now owns that slug', function () {
    $publicationId = createDraftPublicationFixture(slug: 'published-collision-original', title: 'Original draft');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Published title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'published-collision-slug',
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Pending draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 3,
            slug: 'published-collision-pending',
        ));
        $bus->dispatch(new CreatePublication(
            aggregateId: (string) Str::uuid7(),
            entityCode: 'blog',
            slug: 'published-collision-slug',
            payload: draftPayload([
                'en' => ['title' => 'Competing publication', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    $publishedRevisionId = publicationEventId($publicationId, PublicationPublished::class);
    $before = publicationEventCount($publicationId);

    expect($publishedRevisionId)->not->toBeNull();

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new RestoreFromRevision(
        aggregateId: $publicationId,
        revisionEventId: (string) $publishedRevisionId,
        expectedAggregateVersion: 4,
    ))))->toThrow(LogicException::class, 'Publication slug [published-collision-slug] is already used for entity [blog].');

    expect(publicationEventCount($publicationId))->toBe($before)
        ->and(Publication::query()->findOrFail($publicationId)->slug)->toBe('published-collision-pending');
});

it('rejects restoring a corrected publication revision target', function () {
    $publicationId = createDraftPublicationFixture(slug: 'corrected-restore', title: 'Original');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Correctable draft', 'excerpt' => 'Correctable excerpt', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'corrected-restore-target',
        ));
    });

    $targetEventId = publicationEventId($publicationId, PublicationDraftSaved::class);

    expect($targetEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $targetEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: (string) $targetEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected title', 'excerpt' => 'Corrected excerpt', 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                'slug' => 'corrected-restore-target',
            ],
            reason: 'Supersede the original revision before restore',
            expectedAggregateVersion: 2,
        ));
    });

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new RestoreFromRevision(
        aggregateId: $publicationId,
        revisionEventId: (string) $targetEventId,
        expectedAggregateVersion: 2,
    ))))->toThrow(LogicException::class, 'Publication event ['.$targetEventId.'] is not a restorable revision.');

    expect(publicationEventCount($publicationId))->toBe(3);
});

it('rejects restoring a draft revision when another publication now owns that slug', function () {
    $firstPublicationId = createDraftPublicationFixture(slug: 'restore-old-slug', title: 'First title');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $firstPublicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $firstPublicationId,
            payload: draftPayload([
                'en' => ['title' => 'Original restorable draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'restore-old-slug',
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $firstPublicationId,
            payload: draftPayload([
                'en' => ['title' => 'Renamed draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
            slug: 'restore-new-slug',
        ));
    });

    $staleDraftRevisionId = publicationEventId($firstPublicationId, PublicationDraftSaved::class);

    expect($staleDraftRevisionId)->not->toBeNull();

    $secondPublicationId = (string) Str::uuid7();

    withPublicationMutationAccess(function () use ($bus, $secondPublicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $secondPublicationId,
            entityCode: 'blog',
            slug: 'restore-old-slug',
            payload: draftPayload([
                'en' => ['title' => 'Second title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    $before = publicationEventCount($firstPublicationId);

    expect(fn () => withPublicationMutationAccess(fn () => $bus->dispatch(new RestoreFromRevision(
        aggregateId: $firstPublicationId,
        revisionEventId: (string) $staleDraftRevisionId,
        expectedAggregateVersion: 3,
    ))))->toThrow(LogicException::class, 'Publication slug [restore-old-slug] is already used for entity [blog].');

    expect(publicationEventCount($firstPublicationId))->toBe($before)
        ->and(Publication::query()->findOrFail($firstPublicationId)->slug)->toBe('restore-new-slug');
});

it('lists publication history without replaying every restorable revision and hides corrected restore actions', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-listing', title: 'Original');
    $targetEventId = publicationEventId($publicationId, PublicationCreated::class);
    $bus = app(CommandBus::class);

    expect($targetEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $targetEventId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: (string) $targetEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Mark the original revision as superseded',
            expectedAggregateVersion: 2,
        ));
    });

    $query = app(PublicationEventQuery::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rows = collect($query->historyRows($publicationId))->keyBy('event_id');
    } finally {
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
    }

    $snapshotReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], SnapshotStore::TABLE))
        ->count();
    $eventReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], EventStore::TABLE))
        ->count();
    $publicationReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'publications'))
        ->count();

    expect($rows[(string) $targetEventId]['is_restorable'])->toBeFalse()
        ->and($rows[(string) $targetEventId]['is_corrected_target'])->toBeTrue()
        ->and($rows->firstWhere('event_type', PublicationCorrected::class)['corrects_event_id'] ?? null)->toBe($targetEventId)
        ->and($snapshotReads)->toBe(0)
        ->and($eventReads)->toBe(1)
        ->and($publicationReads)->toBeLessThanOrEqual(2);
});

it('renders correction links and marked-corrected states from the visible history window only', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-correction-chain', title: 'Original');
    $targetEventId = publicationEventId($publicationId, PublicationCreated::class);
    $bus = app(CommandBus::class);

    expect($targetEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $targetEventId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: (string) $targetEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Mark the original revision as superseded',
            expectedAggregateVersion: 2,
        ));
    });

    $rows = app(PublicationEventQuery::class)->historyRows($publicationId);
    $correctionRow = collect($rows)->firstWhere('event_type', PublicationCorrected::class);
    $targetRow = collect($rows)->firstWhere('event_id', (string) $targetEventId);

    expect($correctionRow)->not->toBeNull()
        ->and($targetRow)->not->toBeNull();

    $correctionHtml = CorrectionChainView::forHistoryRow($correctionRow, $rows)->toHtml();
    $correctedTargetHtml = CorrectionChainView::forHistoryRow($targetRow, $rows)->toHtml();
    $outsideWindowHtml = CorrectionChainView::forHistoryRow($correctionRow, [$correctionRow])->toHtml();

    expect($correctionHtml)->toContain('Corrects Created')
        ->and($correctedTargetHtml)->toContain('Marked corrected by')
        ->and($outsideWindowHtml)->toContain('outside the loaded history window');
});

it('uses the shared correction presenter inside revision history table rendering', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-page-chain', title: 'Original');
    $targetEventId = publicationEventId($publicationId, PublicationCreated::class);
    $bus = app(CommandBus::class);

    expect($targetEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $targetEventId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: (string) $targetEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected original', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Mark the original revision as superseded',
            expectedAggregateVersion: 2,
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $page = new RevisionHistory;
    $page->record = $publication;

    $formatted = withPublicationDocumentAccess(function () use ($page): string {
        $page->bootedInteractsWithTable();
        $table = $page->getTable();
        $column = $table->getColumns()['corrects_event_id'];
        $row = collect($table->getRecords())->firstWhere('event_type', PublicationCorrected::class);

        expect($row)->not->toBeNull();

        $column->record($row);

        return (string) $column->formatState($row['corrects_event_id']);
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog');

    expect($formatted)->toContain('Corrects Created');
});

it('marks archived, created, and slug-conflicting revisions as non-restorable in publication history rows', function () {
    $bus = app(CommandBus::class);

    $archivedPublicationId = publishFixturePublication('history-archived');
    $archivedRevisionId = publicationEventId($archivedPublicationId, PublicationPublished::class);

    expect($archivedRevisionId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $archivedPublicationId): void {
        $bus->dispatch(new ArchivePublication(
            aggregateId: $archivedPublicationId,
            expectedAggregateVersion: 2,
        ));
    });

    $archivedRows = collect(app(PublicationEventQuery::class)->historyRows($archivedPublicationId))->keyBy('event_id');

    expect($archivedRows[(string) $archivedRevisionId]['is_restorable'])->toBeFalse()
        ->and($archivedRows[(string) $archivedRevisionId]['restore_block_reason'])->toBe('Archived publications must be restored before replaying a revision.');

    $slugConflictPublicationId = createDraftPublicationFixture(slug: 'history-old-slug', title: 'Original');

    withPublicationMutationAccess(function () use ($bus, $slugConflictPublicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $slugConflictPublicationId,
            payload: draftPayload([
                'en' => ['title' => 'Original draft revision', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
            slug: 'history-old-slug',
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $slugConflictPublicationId,
            payload: draftPayload([
                'en' => ['title' => 'Renamed draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
            slug: 'history-new-slug',
        ));
        $bus->dispatch(new CreatePublication(
            aggregateId: (string) Str::uuid7(),
            entityCode: 'blog',
            slug: 'history-old-slug',
            payload: draftPayload([
                'en' => ['title' => 'Second title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    $createdRevisionId = publicationEventId($slugConflictPublicationId, PublicationCreated::class);
    $staleDraftRevisionId = publicationEventId($slugConflictPublicationId, PublicationDraftSaved::class);

    expect($createdRevisionId)->not->toBeNull()
        ->and($staleDraftRevisionId)->not->toBeNull();

    $slugConflictRows = collect(app(PublicationEventQuery::class)->historyRows($slugConflictPublicationId))->keyBy('event_id');

    expect($slugConflictRows[(string) $createdRevisionId]['is_restorable'])->toBeFalse()
        ->and($slugConflictRows[(string) $staleDraftRevisionId]['is_restorable'])->toBeFalse()
        ->and($slugConflictRows[(string) $staleDraftRevisionId]['restore_block_reason'])->toBe('Publication slug [history-old-slug] is already used for entity [blog].');
});

it('keeps publication history reads bounded across long publication timelines', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-bounded-0', title: 'Initial');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        for ($version = 1; $version <= 180; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftPayload([
                    'en' => ['title' => 'Draft '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
                slug: 'history-bounded-'.$version,
            ));
        }
    });

    DB::flushQueryLog();
    DB::enableQueryLog();
    $startedAt = microtime(true);

    try {
        $rows = app(PublicationEventQuery::class)->historyRows($publicationId);
    } finally {
        $elapsed = microtime(true) - $startedAt;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
    }

    $eventStoreReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], EventStore::TABLE))
        ->count();
    $snapshotReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], SnapshotStore::TABLE))
        ->count();
    $publicationReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'publications'))
        ->count();

    expect(count($rows))->toBe(181)
        ->and($eventStoreReads)->toBe(1)
        ->and($snapshotReads)->toBe(0)
        ->and($publicationReads)->toBeLessThanOrEqual(2)
        ->and($elapsed)->toBeLessThan(3.0);
});

it('limits revision history reads to the visible window size', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-window-0', title: 'Initial');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        for ($version = 1; $version <= 180; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftPayload([
                    'en' => ['title' => 'Window '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
                slug: 'history-window-'.$version,
            ));
        }
    });

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $rows = app(PublicationEventQuery::class)->historyRows($publicationId, 50);
    } finally {
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
    }

    $eventStoreReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], EventStore::TABLE))
        ->count();
    $snapshotReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], SnapshotStore::TABLE))
        ->count();
    $publicationReads = collect($queries)
        ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
            && str_contains((string) $query['query'], 'publications'))
        ->count();

    expect(count($rows))->toBe(50)
        ->and($rows[0]['aggregate_version'])->toBe(181)
        ->and($rows[array_key_last($rows)]['aggregate_version'])->toBe(132)
        ->and($eventStoreReads)->toBe(1)
        ->and($snapshotReads)->toBe(0)
        ->and($publicationReads)->toBeLessThanOrEqual(2);
});

it('uses the publication history index for the visible revision window query', function () {
    $publicationId = createDraftPublicationFixture(slug: 'history-plan-0', title: 'Initial');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        for ($version = 1; $version <= 400; $version++) {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftPayload([
                    'en' => ['title' => 'Plan '.$version, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: $version,
                slug: 'history-plan-'.$version,
            ));
        }
    });

    $result = DB::selectOne(
        'EXPLAIN (FORMAT JSON) '
        .'SELECT event_id, event_type, aggregate_version, metadata, payload, recorded_at '
        .'FROM '.EventStore::TABLE.' '
        .'WHERE aggregate_type = ? AND aggregate_id = ? '
        .'ORDER BY aggregate_version DESC, recorded_at DESC, event_id DESC '
        .'LIMIT 50',
        [PublicationAggregate::TYPE, $publicationId],
    );

    $planJson = $result?->{'QUERY PLAN'} ?? null;

    expect(is_string($planJson))->toBeTrue();

    /** @var array<int, array{Plan: array<string, mixed>}> $decoded */
    $decoded = json_decode((string) $planJson, true, flags: JSON_THROW_ON_ERROR);
    $plan = $decoded[0]['Plan'] ?? [];
    $planNodes = flattenExplainPlanNodeTypes($plan);
    $indexNames = flattenExplainPlanIndexNames($plan);

    expect($indexNames)->toContain('photon_events_publication_history_idx')
        ->and($planNodes)->not->toContain('Sort');
});

it('returns the same authorization denial for broad publication access probes whether or not the news aggregate exists', function () {
    $existingPublicationId = createDraftPublicationFixture(entityCode: 'news', slug: 'restore-auth-existing', title: 'Existing');
    withPublicationMutationAccess(function () use ($existingPublicationId): void {
        app(CommandBus::class)->dispatch(new PublishPublication(
            aggregateId: $existingPublicationId,
            expectedAggregateVersion: 1,
        ));
    });
    $existingRevisionId = publicationEventId($existingPublicationId, PublicationPublished::class);
    $missingPublicationId = (string) Str::uuid7();

    expect($existingRevisionId)->not->toBeNull();

    $existingProbe = fn () => withPublicationRequestMutationAuthorizer(
        fn () => app(CommandBus::class)->dispatch(new RestoreFromRevision(
            aggregateId: $existingPublicationId,
            revisionEventId: (string) $existingRevisionId,
            expectedAggregateVersion: 2,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications',
        publicationRequestActor(id: 'restore-existing-probe', name: 'Restore Existing Probe', email: 'restore-existing-probe@example.test'),
    );
    $missingProbe = fn () => withPublicationRequestMutationAuthorizer(
        fn () => app(CommandBus::class)->dispatch(new RestoreFromRevision(
            aggregateId: $missingPublicationId,
            revisionEventId: (string) Str::uuid7(),
            expectedAggregateVersion: 0,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications',
        publicationRequestActor(id: 'restore-missing-probe', name: 'Restore Missing Probe', email: 'restore-missing-probe@example.test'),
    );

    $existingQueryCounts = capturePublicationStateLoadCounts($existingProbe);
    $missingQueryCounts = capturePublicationStateLoadCounts($missingProbe);

    expect($existingQueryCounts['event_store_reads'])->toBe(0)
        ->and($existingQueryCounts['snapshot_reads'])->toBe(0)
        ->and($missingQueryCounts['event_store_reads'])->toBe(0)
        ->and($missingQueryCounts['snapshot_reads'])->toBe(0);
});

it('exposes command-backed publication resource pages and dedicated lifecycle actions', function () {
    $resourcePages = PublicationResource::getPages();
    $entityResourceClass = GeneratedPublicationResourceRegistry::forEntity('blog');
    $entityPages = $entityResourceClass::getPages();

    $listPage = new class extends ListPublications
    {
        public function exposedHeaderActions(): array
        {
            return $this->getHeaderActions();
        }
    };

    $table = PublicationResource::table(Table::make($listPage));

    expect(PublicationResource::allowsMutationActions())->toBeTrue()
        ->and($entityResourceClass::allowsMutationActions())->toBeTrue()
        ->and(array_keys($resourcePages))->toBe(['index', 'create', 'edit', 'history'])
        ->and(array_keys($entityPages))->toBe(['index', 'create', 'edit', 'history'])
        ->and($listPage->exposedHeaderActions())->toHaveCount(1)
        ->and($table->hasAction('edit'))->toBeTrue()
        ->and($table->getFlatBulkActions())->toBe([])
        ->and(PublicationResource::getModel())->toBe(Publication::class)
        ->and(PublicationResource::commandForCreate([
            'entity_code' => 'blog',
            'slug' => 'resource-command',
            'en' => ['title' => 'Resource command', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ], 'publication-1'))->toBeInstanceOf(CreatePublication::class)
        ->and(PublicationResource::commandForUpdate(
            new Publication(['id' => 'publication-1', 'slug' => 'resource-command', 'current_aggregate_version' => 4]),
            [
                'expected_aggregate_version' => 4,
                'slug' => 'resource-command-updated',
                'en' => ['title' => 'Updated title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ],
        ))->toBeInstanceOf(SavePublicationDraft::class)
        ->and(PublicationResource::commandForDelete(
            new Publication(['id' => 'publication-1', 'current_aggregate_version' => 4]),
        ))->toBeInstanceOf(ArchivePublication::class)
        ->and(is_subclass_of(PublicPublicationResourceAlias::class, PublicationResource::class))->toBeTrue()
        ->and(CreatePublicationPage::class)->toBeString()
        ->and(EditPublicationPage::class)->toBeString()
        ->and(PublishDraftAction::make()->getName())->toBe('publishDraft')
        ->and(DiscardDraftAction::make()->getName())->toBe('discardDraft')
        ->and(ArchiveAction::make()->getName())->toBe('archivePublication')
        ->and(RestoreAction::make()->getName())->toBe('restorePublication')
        ->and(CorrectAction::make()->getName())->toBe('correctPublication');
});

it('registers publication with photon registries', function () {
    $eventTypes = app(EventTypeRegistry::class);
    $draftAware = app(DraftAwareProjectionRegistry::class);
    $projectionModels = app(ProjectionModelRegistry::class);
    $aggregates = app(AggregateRegistry::class);
    $projectors = iterator_to_array(app(ProjectorRegistry::class)->all());
    $handlers = app(CommandBus::class)->registeredHandlers();
    $cache = app(PublicationCorrectionCache::class);

    expect($eventTypes->isRegistered(PublicationCreated::class))->toBeTrue()
        ->and($aggregates->classFor(PublicationAggregate::TYPE))->toBe(PublicationAggregate::class)
        ->and($draftAware->for(PublicationAggregate::TYPE)?->table)->toBe('publications')
        ->and($draftAware->for(PublicationAggregate::TYPE)?->mergeSurfaceProvider)->toBe(PublicationMergeSurfaceProvider::class)
        ->and($projectionModels->classFor(PublicationAggregate::TYPE))->toBe(Publication::class)
        ->and(collect($projectors)->contains(fn ($projector) => $projector instanceof PublicationProjector))->toBeTrue()
        ->and($handlers)->toHaveKey(CreatePublication::class)
        ->and($handlers)->toHaveKey(DiscardPublicationDraft::class)
        ->and($handlers)->toHaveKey(PublishPublication::class)
        ->and($handlers)->toHaveKey(ResolvePublicationDraftConflict::class)
        ->and($eventTypes->isRegistered(PublicationDraftDiscarded::class))->toBeTrue()
        ->and(app(PublicationCorrectionCache::class))->toBe($cache);
});

it('discards pending publication drafts through a dedicated command event', function () {
    $publicationId = (string) Str::uuid7();
    $createdEvent = new PublicationCreated(
        publicationId: $publicationId,
        entityCode: 'blog',
        slug: 'discard-draft',
        payload: draftPayload([
            'en' => ['title' => 'Original draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );
    $publishedEvent = new PublicationPublished(
        publicationId: $publicationId,
        payload: draftPayload([
            'en' => ['title' => 'Published version', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );
    $savedDraftEvent = new PublicationDraftSaved(
        publicationId: $publicationId,
        slug: 'discard-draft',
        payload: draftPayload([
            'en' => ['title' => 'Pending discard', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );
    $discardedEvent = new PublicationDraftDiscarded(
        publicationId: $publicationId,
    );

    $aggregate = PublicationAggregate::reconstitute([
        $createdEvent,
        $publishedEvent,
        $savedDraftEvent,
        $discardedEvent,
    ]);

    expect($aggregate->draftPayload())->toBeNull()
        ->and($aggregate->draftAggregateVersion())->toBeNull()
        ->and($aggregate->draftBaseEventId())->toBeNull()
        ->and($aggregate->title())->toBe('Published version')
        ->and($aggregate->currentAggregateVersion())->toBe(4);
});

it('requires a human reason for publication corrections', function () {
    expect(fn () => new CorrectPublicationEvent(
        aggregateId: (string) Str::uuid7(),
        correctedEventId: (string) Str::uuid7(),
        replacementPayload: ['slug' => 'ignored'],
        reason: ' ',
        expectedAggregateVersion: 1,
    ))->toThrow(InvalidArgumentException::class);
});

it('previews pre-snapshot publication corrections without replaying draft state incorrectly', function () {
    $publicationId = (string) Str::uuid7();
    $createdEvent = new PublicationCreated(
        publicationId: $publicationId,
        entityCode: 'blog',
        slug: 'preview-correction',
        payload: draftPayload([
            'en' => ['title' => 'Original draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );
    $publishedEvent = new PublicationPublished(
        publicationId: $publicationId,
        payload: draftPayload([
            'en' => ['title' => 'Published version', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );
    $savedDraftEvent = new PublicationDraftSaved(
        publicationId: $publicationId,
        slug: 'preview-correction',
        payload: draftPayload([
            'en' => ['title' => 'Draft 2', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
        ]),
    );

    $preview = PublicationAggregate::previewCorrectionFromHistory(
        [$createdEvent, $publishedEvent, $savedDraftEvent],
        new PublicationCorrected(
            publicationId: $publicationId,
            correctedEventId: $publishedEvent->eventId,
            correctedEventType: PublicationPublished::class,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Corrected in preview', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Preview the corrected published payload',
        ),
    );

    expect($preview->currentPayload()['locales']['en']['title'])->toBe('Corrected in preview')
        ->and($preview->draftPayload()['locales']['en']['title'])->toBe('Draft 2');
});

it('round-trips the publication migrations with a working down path', function () {
    expect(Schema::hasTable('publication_entity_scopes'))->toBeTrue()
        ->and(Schema::hasTable('publications'))->toBeTrue()
        ->and(Schema::hasTable('publication_translations'))->toBeTrue();

    $constraint = DB::table('information_schema.table_constraints')
        ->where('table_name', 'publications')
        ->where('constraint_type', 'FOREIGN KEY')
        ->where('constraint_name', 'publications_draft_base_event_id_foreign')
        ->exists();

    expect($constraint)->toBeTrue();

    Artisan::call('migrate:rollback', [
        '--path' => realpath(__DIR__.'/../../../database/migrations'),
        '--realpath' => true,
        '--force' => true,
    ]);

    expect(Schema::hasTable('publication_translations'))->toBeFalse()
        ->and(Schema::hasTable('publication_entity_scopes'))->toBeFalse()
        ->and(Schema::hasTable('publications'))->toBeFalse();

    Artisan::call('migrate:fresh', [
        '--force' => true,
    ]);

    expect(Schema::hasTable('publication_entity_scopes'))->toBeTrue()
        ->and(Schema::hasTable('publications'))->toBeTrue()
        ->and(Schema::hasTable('publication_translations'))->toBeTrue()
        ->and(Schema::hasTable('migrations'))->toBeTrue();
});

it('denies unauthorized request publication mutations across every handler path', function () {
    $bus = app(CommandBus::class);
    $createAggregateId = (string) Str::uuid7();
    $draftId = createDraftPublicationFixture(slug: 'deny-draft', title: 'Draft');
    $publishedId = publishFixturePublication('deny-published');
    $archivedId = archiveFixturePublication('deny-archived');
    $revisionRestoreId = publishFixturePublication('deny-revision-restore');
    $correctableId = createDraftPublicationFixture(slug: 'deny-correctable', title: 'Correctable');
    $resolveConflictId = staleResolvePublicationFixture('deny-resolve');
    $revisionEventId = publicationEventId($revisionRestoreId, PublicationPublished::class);
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);

    expect($revisionEventId)->not->toBeNull();

    $cases = [
        'create' => [
            'aggregate_id' => $createAggregateId,
            'command' => new CreatePublication(
                aggregateId: $createAggregateId,
                entityCode: 'blog',
                slug: 'unauthorized-publication',
                payload: draftPayload([
                    'en' => ['title' => 'Unauthorized', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 0,
            ),
        ],
        'save draft' => [
            'aggregate_id' => $publishedId,
            'command' => new SavePublicationDraft(
                aggregateId: $publishedId,
                payload: draftPayload([
                    'en' => ['title' => 'Unauthorized draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            ),
        ],
        'publish' => [
            'aggregate_id' => $draftId,
            'command' => new PublishPublication(
                aggregateId: $draftId,
                expectedAggregateVersion: 1,
            ),
        ],
        'archive' => [
            'aggregate_id' => $publishedId,
            'command' => new ArchivePublication(
                aggregateId: $publishedId,
                expectedAggregateVersion: 2,
            ),
        ],
        'restore' => [
            'aggregate_id' => $archivedId,
            'command' => new RestorePublication(
                aggregateId: $archivedId,
                expectedAggregateVersion: 3,
            ),
        ],
        'restore revision' => [
            'aggregate_id' => $revisionRestoreId,
            'command' => new RestoreFromRevision(
                aggregateId: $revisionRestoreId,
                revisionEventId: (string) $revisionEventId,
                expectedAggregateVersion: 2,
            ),
        ],
        'correct' => [
            'aggregate_id' => $correctableId,
            'command' => new CorrectPublicationEvent(
                aggregateId: $correctableId,
                correctedEventId: $createdEventId,
                replacementPayload: [
                    'slug' => 'unauthorized-correction',
                ],
                reason: 'Unauthorized correction probe',
                expectedAggregateVersion: 1,
            ),
        ],
        'resolve stale draft conflict' => [
            'aggregate_id' => $resolveConflictId,
            'command' => new ResolvePublicationDraftConflict(
                aggregateId: $resolveConflictId,
                fieldSelections: ['en.title' => 'draft', 'published_at' => 'current'],
                expectedAggregateVersion: publicationAggregateVersion($resolveConflictId),
            ),
        ],
    ];

    foreach ($cases as $label => $case) {
        $before = publicationEventCount($case['aggregate_id']);
        $user = publicationRequestActor(id: 'deny-'.$label, name: 'Denied '.$label, email: $label.'@example.test');

        expect(fn () => withPublicationRequestMutationAccess(
            fn () => $bus->dispatch($case['command']),
            allowed: false,
            user: $user,
        ))->toThrow(AuthorizationException::class);

        expect(publicationEventCount($case['aggregate_id']))->toBe($before);
    }
});

it('rejects denied request publication mutations before touching publication event streams or snapshots', function () {
    $bus = app(CommandBus::class);
    $createId = (string) Str::uuid7();
    $draftId = createDraftPublicationFixture(slug: 'preauth-draft', title: 'Draft');
    $publishedId = publishFixturePublication('preauth-published');
    $archivedId = archiveFixturePublication('preauth-archived');
    $revisionRestoreId = publishFixturePublication('preauth-revision-restore');
    $correctableId = createDraftPublicationFixture(slug: 'preauth-correctable', title: 'Correctable');
    $resolveConflictId = staleResolvePublicationFixture('preauth-resolve');
    $revisionEventId = publicationEventId($revisionRestoreId, PublicationPublished::class);
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);

    expect($revisionEventId)->not->toBeNull();

    $cases = [
        'create' => new CreatePublication(
            aggregateId: $createId,
            entityCode: 'blog',
            slug: 'preauth-create',
            payload: draftPayload([
                'en' => ['title' => 'Blocked create', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ),
        'save draft' => new SavePublicationDraft(
            aggregateId: $publishedId,
            payload: draftPayload([
                'en' => ['title' => 'Blocked draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
        ),
        'publish' => new PublishPublication(
            aggregateId: $draftId,
            expectedAggregateVersion: 1,
        ),
        'archive' => new ArchivePublication(
            aggregateId: $publishedId,
            expectedAggregateVersion: 2,
        ),
        'restore' => new RestorePublication(
            aggregateId: $archivedId,
            expectedAggregateVersion: 3,
        ),
        'restore revision' => new RestoreFromRevision(
            aggregateId: $revisionRestoreId,
            revisionEventId: (string) $revisionEventId,
            expectedAggregateVersion: 2,
        ),
        'correct' => new CorrectPublicationEvent(
            aggregateId: $correctableId,
            correctedEventId: $createdEventId,
            replacementPayload: ['slug' => 'blocked-correction'],
            reason: 'Denied correction probe',
            expectedAggregateVersion: 1,
        ),
        'resolve stale draft conflict' => new ResolvePublicationDraftConflict(
            aggregateId: $resolveConflictId,
            fieldSelections: ['en.title' => 'draft', 'published_at' => 'current'],
            expectedAggregateVersion: publicationAggregateVersion($resolveConflictId),
        ),
    ];

    foreach ($cases as $label => $command) {
        $queryCounts = capturePublicationStateLoadCounts(function () use ($bus, $command, $label): void {
            withPublicationRequestMutationAccess(
                fn () => $bus->dispatch($command),
                allowed: false,
                user: publicationRequestActor(id: 'preauth-'.$label, name: 'Denied '.$label, email: $label.'@example.test'),
            );
        });

        expect($queryCounts['event_store_reads'], $label.' '.json_encode($queryCounts, JSON_THROW_ON_ERROR))->toBe(0)
            ->and($queryCounts['snapshot_reads'])->toBe(0);
    }
});

it('requires exact entity-scoped request permission for publication mutations', function () {
    $bus = app(CommandBus::class);
    $draftId = createDraftPublicationFixture(slug: 'scoped-draft', title: 'Draft');
    $publishedId = publishFixturePublication('scoped-published');
    $archivedId = archiveFixturePublication('scoped-archived');
    $revisionRestoreId = publishFixturePublication('scoped-revision-restore');
    $correctableId = createDraftPublicationFixture(slug: 'scoped-correctable', title: 'Correctable');
    $revisionEventId = publicationEventId($revisionRestoreId, PublicationPublished::class);
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);

    expect($revisionEventId)->not->toBeNull();

    $cases = [
        'save draft' => [
            'aggregate_id' => $publishedId,
            'command' => new SavePublicationDraft(
                aggregateId: $publishedId,
                payload: draftPayload([
                    'en' => ['title' => 'Scoped draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            ),
        ],
        'publish' => [
            'aggregate_id' => $draftId,
            'command' => new PublishPublication(
                aggregateId: $draftId,
                expectedAggregateVersion: 1,
            ),
        ],
        'archive' => [
            'aggregate_id' => $publishedId,
            'command' => new ArchivePublication(
                aggregateId: $publishedId,
                expectedAggregateVersion: 2,
            ),
        ],
        'restore' => [
            'aggregate_id' => $archivedId,
            'command' => new RestorePublication(
                aggregateId: $archivedId,
                expectedAggregateVersion: 3,
            ),
        ],
        'restore revision' => [
            'aggregate_id' => $revisionRestoreId,
            'command' => new RestoreFromRevision(
                aggregateId: $revisionRestoreId,
                revisionEventId: (string) $revisionEventId,
                expectedAggregateVersion: 2,
            ),
        ],
        'correct' => [
            'aggregate_id' => $correctableId,
            'command' => new CorrectPublicationEvent(
                aggregateId: $correctableId,
                correctedEventId: $createdEventId,
                replacementPayload: ['slug' => 'scoped-correction'],
                reason: 'Scoped correction probe',
                expectedAggregateVersion: 1,
            ),
        ],
    ];

    foreach ($cases as $label => $case) {
        $before = publicationEventCount($case['aggregate_id']);

        expect(fn () => withPublicationRequestMutationAuthorizer(
            fn () => $bus->dispatch($case['command']),
            static fn (string $documentKey): bool => $documentKey === 'publications',
            publicationRequestActor(id: 'scoped-'.$label, name: 'Scoped '.$label, email: $label.'@example.test'),
        ))->toThrow(AuthorizationException::class);

        expect(publicationEventCount($case['aggregate_id']))->toBe($before);
    }
});

it('requires exact entity-scoped request permission when the publication projection row is missing', function () {
    $bus = app(CommandBus::class);
    $draftId = createDraftPublicationFixture(slug: 'missing-projection-draft', title: 'Draft');
    $publishedId = publishFixturePublication('missing-projection-published');
    $archivedId = archiveFixturePublication('missing-projection-archived');
    $revisionRestoreId = publishFixturePublication('missing-projection-revision-restore');
    $correctableId = createDraftPublicationFixture(slug: 'missing-projection-correctable', title: 'Correctable');
    $revisionEventId = publicationEventId($revisionRestoreId, PublicationPublished::class);
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);

    expect($revisionEventId)->not->toBeNull();

    $cases = [
        'save draft' => [
            'aggregate_id' => $publishedId,
            'command' => new SavePublicationDraft(
                aggregateId: $publishedId,
                payload: draftPayload([
                    'en' => ['title' => 'Missing projection draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            ),
        ],
        'publish' => [
            'aggregate_id' => $draftId,
            'command' => new PublishPublication(
                aggregateId: $draftId,
                expectedAggregateVersion: 1,
            ),
        ],
        'archive' => [
            'aggregate_id' => $publishedId,
            'command' => new ArchivePublication(
                aggregateId: $publishedId,
                expectedAggregateVersion: 2,
            ),
        ],
        'restore' => [
            'aggregate_id' => $archivedId,
            'command' => new RestorePublication(
                aggregateId: $archivedId,
                expectedAggregateVersion: 3,
            ),
        ],
        'restore revision' => [
            'aggregate_id' => $revisionRestoreId,
            'command' => new RestoreFromRevision(
                aggregateId: $revisionRestoreId,
                revisionEventId: (string) $revisionEventId,
                expectedAggregateVersion: 2,
            ),
        ],
        'correct' => [
            'aggregate_id' => $correctableId,
            'command' => new CorrectPublicationEvent(
                aggregateId: $correctableId,
                correctedEventId: $createdEventId,
                replacementPayload: ['slug' => 'missing-projection-correction'],
                reason: 'Missing projection correction probe',
                expectedAggregateVersion: 1,
            ),
        ],
    ];

    foreach ($cases as $label => $case) {
        DB::table('publication_translations')
            ->where('publication_id', $case['aggregate_id'])
            ->delete();
        DB::table('publications')
            ->where('id', $case['aggregate_id'])
            ->delete();

        $before = publicationEventCount($case['aggregate_id']);

        $queryCounts = capturePublicationStateLoadCounts(function () use ($bus, $case, $label): void {
            withPublicationRequestMutationAuthorizer(
                fn () => $bus->dispatch($case['command']),
                static fn (string $documentKey): bool => $documentKey === 'publications',
                publicationRequestActor(id: 'missing-'.$label, name: 'Missing '.$label, email: $label.'@example.test'),
            );
        });

        expect(publicationEventCount($case['aggregate_id']))->toBe($before);
        expect($queryCounts['event_store_reads'], $label.' '.json_encode($queryCounts, JSON_THROW_ON_ERROR))->toBe(0)
            ->and($queryCounts['snapshot_reads'])->toBe(0);
    }
});

it('accepts exact entity-scoped request permission when the publication projection row is missing', function () {
    $publicationId = publishFixturePublication('missing-projection-allowed');
    $bus = app(CommandBus::class);

    DB::table('publication_translations')
        ->where('publication_id', $publicationId)
        ->delete();
    DB::table('publications')
        ->where('id', $publicationId)
        ->delete();

    withPublicationRequestMutationAuthorizer(
        fn () => $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Allowed scoped draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
        )),
        static fn (string $documentKey): bool => $documentKey === 'publications.blog',
        publicationRequestActor(id: 'allowed-missing', name: 'Allowed Missing', email: 'allowed-missing@example.test'),
    );

    $latest = latestPublicationEventRow($publicationId);

    expect($latest->event_type)->toBe(PublicationDraftSaved::class);
});

it('fails closed before touching event streams when the publication scope lookup row is missing', function () {
    $bus = app(CommandBus::class);
    $draftId = createDraftPublicationFixture(slug: 'missing-scope-draft', title: 'Draft');
    $publishedId = publishFixturePublication('missing-scope-published');
    $archivedId = archiveFixturePublication('missing-scope-archived');
    $correctableId = createDraftPublicationFixture(slug: 'missing-scope-correctable', title: 'Correctable');
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);
    $restoreRevisionEventId = publicationEventId($publishedId, PublicationPublished::class);

    expect($restoreRevisionEventId)->not->toBeNull();

    $cases = [
        'save draft' => [
            'aggregate_id' => $publishedId,
            'command' => new SavePublicationDraft(
                aggregateId: $publishedId,
                payload: draftPayload([
                    'en' => ['title' => 'Blocked missing scope draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            ),
        ],
        'publish' => [
            'aggregate_id' => $draftId,
            'command' => new PublishPublication(
                aggregateId: $draftId,
                expectedAggregateVersion: 1,
            ),
        ],
        'archive' => [
            'aggregate_id' => $publishedId,
            'command' => new ArchivePublication(
                aggregateId: $publishedId,
                expectedAggregateVersion: 2,
            ),
        ],
        'restore' => [
            'aggregate_id' => $archivedId,
            'command' => new RestorePublication(
                aggregateId: $archivedId,
                expectedAggregateVersion: 3,
            ),
        ],
        'restore revision' => [
            'aggregate_id' => $publishedId,
            'command' => new RestoreFromRevision(
                aggregateId: $publishedId,
                revisionEventId: (string) $restoreRevisionEventId,
                expectedAggregateVersion: 2,
            ),
        ],
        'correct' => [
            'aggregate_id' => $correctableId,
            'command' => new CorrectPublicationEvent(
                aggregateId: $correctableId,
                correctedEventId: $createdEventId,
                replacementPayload: ['slug' => 'missing-scope-correction'],
                reason: 'Missing scope correction probe',
                expectedAggregateVersion: 1,
            ),
        ],
    ];

    foreach ($cases as $label => $case) {
        DB::table('publication_entity_scopes')
            ->where('publication_id', $case['aggregate_id'])
            ->delete();

        $before = publicationEventCount($case['aggregate_id']);
        $queryCounts = capturePublicationStateLoadCounts(function () use ($bus, $case, $label): void {
            withPublicationRequestMutationAuthorizer(
                fn () => $bus->dispatch($case['command']),
                static fn (string $documentKey): bool => $documentKey === 'publications',
                publicationRequestActor(id: 'missing-scope-'.$label, name: 'Missing Scope '.$label, email: 'missing-scope-'.$label.'@example.test'),
            );
        });

        expect(publicationEventCount($case['aggregate_id']))->toBe($before);
        expect($queryCounts['event_store_reads'], $label.' '.json_encode($queryCounts, JSON_THROW_ON_ERROR))->toBe(0)
            ->and($queryCounts['snapshot_reads'])->toBe(0);
    }
});

it('does not allow entity-scoped mutation requests when the publication scope lookup row is missing', function () {
    $publicationId = publishFixturePublication('missing-scope-entity-only');
    $bus = app(CommandBus::class);

    DB::table('publication_entity_scopes')
        ->where('publication_id', $publicationId)
        ->delete();

    $before = publicationEventCount($publicationId);
    $queryCounts = capturePublicationStateLoadCounts(function () use ($bus, $publicationId): void {
        withPublicationRequestMutationAuthorizer(
            fn () => $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: draftPayload([
                    'en' => ['title' => 'Entity scoped but unresolved', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            )),
            static fn (string $documentKey): bool => $documentKey === 'publications.blog',
            publicationRequestActor(id: 'missing-scope-entity', name: 'Missing Scope Entity', email: 'missing-scope-entity@example.test'),
        );
    });

    expect(publicationEventCount($publicationId))->toBe($before)
        ->and($queryCounts['event_store_reads'])->toBe(0)
        ->and($queryCounts['snapshot_reads'])->toBe(0);
});

it('rejects request-authorized publication mutations without a concrete actor across every handler path', function () {
    $bus = app(CommandBus::class);
    $createAggregateId = (string) Str::uuid7();
    $draftId = createDraftPublicationFixture(slug: 'anon-draft', title: 'Draft');
    $publishedId = publishFixturePublication('anon-published');
    $archivedId = archiveFixturePublication('anon-archived');
    $revisionRestoreId = publishFixturePublication('anon-revision-restore');
    $correctableId = createDraftPublicationFixture(slug: 'anon-correctable', title: 'Correctable');
    $resolveConflictId = staleResolvePublicationFixture('anon-resolve');
    $revisionEventId = publicationEventId($revisionRestoreId, PublicationPublished::class);
    $createdEventId = publicationEventId($correctableId, PublicationCreated::class);

    expect($revisionEventId)->not->toBeNull();

    $cases = [
        'create' => [
            'aggregate_id' => $createAggregateId,
            'command' => new CreatePublication(
                aggregateId: $createAggregateId,
                entityCode: 'blog',
                slug: 'anonymous-publication',
                payload: draftPayload([
                    'en' => ['title' => 'Anonymous', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 0,
            ),
        ],
        'save draft' => [
            'aggregate_id' => $publishedId,
            'command' => new SavePublicationDraft(
                aggregateId: $publishedId,
                payload: draftPayload([
                    'en' => ['title' => 'Anonymous draft', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            ),
        ],
        'publish' => [
            'aggregate_id' => $draftId,
            'command' => new PublishPublication(
                aggregateId: $draftId,
                expectedAggregateVersion: 1,
            ),
        ],
        'archive' => [
            'aggregate_id' => $publishedId,
            'command' => new ArchivePublication(
                aggregateId: $publishedId,
                expectedAggregateVersion: 2,
            ),
        ],
        'restore' => [
            'aggregate_id' => $archivedId,
            'command' => new RestorePublication(
                aggregateId: $archivedId,
                expectedAggregateVersion: 3,
            ),
        ],
        'restore revision' => [
            'aggregate_id' => $revisionRestoreId,
            'command' => new RestoreFromRevision(
                aggregateId: $revisionRestoreId,
                revisionEventId: (string) $revisionEventId,
                expectedAggregateVersion: 2,
            ),
        ],
        'correct' => [
            'aggregate_id' => $correctableId,
            'command' => new CorrectPublicationEvent(
                aggregateId: $correctableId,
                correctedEventId: $createdEventId,
                replacementPayload: [
                    'slug' => 'anonymous-correction',
                ],
                reason: 'Anonymous correction probe',
                expectedAggregateVersion: 1,
            ),
        ],
        'resolve stale draft conflict' => [
            'aggregate_id' => $resolveConflictId,
            'command' => new ResolvePublicationDraftConflict(
                aggregateId: $resolveConflictId,
                fieldSelections: ['en.title' => 'draft', 'published_at' => 'current'],
                expectedAggregateVersion: publicationAggregateVersion($resolveConflictId),
            ),
        ],
    ];

    foreach ($cases as $case) {
        $before = publicationEventCount($case['aggregate_id']);

        expect(fn () => withPublicationRequestMutationAccess(
            fn () => $bus->dispatch($case['command']),
            allowed: true,
            user: null,
        ))->toThrow(AuthorizationException::class);

        expect(publicationEventCount($case['aggregate_id']))->toBe($before);
    }
});

it('stamps concrete request actors onto every publication command event', function () {
    $bus = app(CommandBus::class);
    $createPublicationId = (string) Str::uuid7();
    $saveDraftPublicationId = publishFixturePublication('actor-save-draft');
    $publishPublicationId = createDraftPublicationFixture(slug: 'actor-publish', title: 'Actor Publish');
    $archivePublicationId = publishFixturePublication('actor-archive');
    $restorePublicationId = archiveFixturePublication('actor-restore');
    $restoreRevisionPublicationId = publishFixturePublication('actor-restore-revision');
    $correctPublicationId = createDraftPublicationFixture(slug: 'actor-correct', title: 'Actor Correct');
    $resolveConflictPublicationId = staleResolvePublicationFixture('actor-resolve');
    $restoreRevisionEventId = publicationEventId($restoreRevisionPublicationId, PublicationPublished::class);
    $correctedEventId = publicationEventId($correctPublicationId, PublicationCreated::class);

    expect($restoreRevisionEventId)->not->toBeNull();

    $cases = [
        [
            'user' => publicationRequestActor(id: 'user-10', name: 'Create Actor', email: 'create@example.test'),
            'aggregate_id' => $createPublicationId,
            'event_type' => PublicationCreated::class,
            'dispatch' => fn () => $bus->dispatch(new CreatePublication(
                aggregateId: $createPublicationId,
                entityCode: 'blog',
                slug: 'actor-create',
                payload: draftPayload([
                    'en' => ['title' => 'Create Actor', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 0,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-11', name: 'Draft Actor', email: 'draft@example.test'),
            'aggregate_id' => $saveDraftPublicationId,
            'event_type' => PublicationDraftSaved::class,
            'dispatch' => fn () => $bus->dispatch(new SavePublicationDraft(
                aggregateId: $saveDraftPublicationId,
                payload: draftPayload([
                    'en' => ['title' => 'Draft Actor', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
                expectedAggregateVersion: 2,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-12', name: 'Publish Actor', email: 'publish@example.test'),
            'aggregate_id' => $publishPublicationId,
            'event_type' => PublicationPublished::class,
            'dispatch' => fn () => $bus->dispatch(new PublishPublication(
                aggregateId: $publishPublicationId,
                expectedAggregateVersion: 1,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-13', name: 'Archive Actor', email: 'archive@example.test'),
            'aggregate_id' => $archivePublicationId,
            'event_type' => PublicationArchived::class,
            'dispatch' => fn () => $bus->dispatch(new ArchivePublication(
                aggregateId: $archivePublicationId,
                expectedAggregateVersion: 2,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-14', name: 'Restore Actor', email: 'restore@example.test'),
            'aggregate_id' => $restorePublicationId,
            'event_type' => PublicationRestored::class,
            'dispatch' => fn () => $bus->dispatch(new RestorePublication(
                aggregateId: $restorePublicationId,
                expectedAggregateVersion: 3,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-16', name: 'Restore Revision Actor', email: 'restore-revision@example.test'),
            'aggregate_id' => $restoreRevisionPublicationId,
            'event_type' => PublicationPublished::class,
            'dispatch' => fn () => $bus->dispatch(new RestoreFromRevision(
                aggregateId: $restoreRevisionPublicationId,
                revisionEventId: (string) $restoreRevisionEventId,
                expectedAggregateVersion: 2,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-15', name: 'Correct Actor', email: 'correct@example.test'),
            'aggregate_id' => $correctPublicationId,
            'event_type' => PublicationCorrected::class,
            'dispatch' => fn () => $bus->dispatch(new CorrectPublicationEvent(
                aggregateId: $correctPublicationId,
                correctedEventId: $correctedEventId,
                replacementPayload: [
                    'slug' => 'actor-corrected',
                ],
                reason: 'Stamp the request actor on a correction',
                expectedAggregateVersion: 1,
            )),
        ],
        [
            'user' => publicationRequestActor(id: 'user-17', name: 'Resolve Actor', email: 'resolve@example.test'),
            'aggregate_id' => $resolveConflictPublicationId,
            'event_type' => DraftConflictResolved::class,
            'dispatch' => fn () => $bus->dispatch(new ResolvePublicationDraftConflict(
                aggregateId: $resolveConflictPublicationId,
                fieldSelections: ['en.title' => 'draft', 'published_at' => 'current'],
                expectedAggregateVersion: publicationAggregateVersion($resolveConflictPublicationId),
            )),
        ],
    ];

    foreach ($cases as $case) {
        withPublicationRequestMutationAccess(
            $case['dispatch'],
            allowed: true,
            user: $case['user'],
        );

        $row = latestPublicationEventRow($case['aggregate_id']);
        $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);
        $expectedActor = publicationActorString($case['user']);

        expect($row->event_type)->toBe($case['event_type'])
            ->and($metadata['actor'] ?? null)->toBe($expectedActor)
            ->and($metadata['actor'] ?? null)->not->toBe('System');
    }
});

it('serializes hostile request actor fields without ambiguous publication audit metadata', function () {
    $bus = app(CommandBus::class);
    $publicationId = (string) Str::uuid7();
    $user = publicationRequestActor(
        id: "user:15|bad\nid",
        name: "Eve|Root\nEditor",
        email: 'hostile@example.test',
    );

    withPublicationRequestMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'hostile-actor',
            payload: draftPayload([
                'en' => ['title' => 'Hostile Actor', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    }, allowed: true, user: $user);

    $row = latestPublicationEventRow($publicationId);
    $metadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);
    $actor = (string) ($metadata['actor'] ?? '');
    $decodedActor = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);

    expect($decodedActor)->toBe([
        'type' => 'PublicationTestRequestActor',
        'id' => "user:15|bad\nid",
        'label' => "Eve|Root\nEditor",
    ])->and($actor)->not->toContain("|\n")
        ->and($actor)->not->toContain(":\n");
});

it('routes publication create pages through the shared event-sourced mutation trait', function () {
    expect(class_uses_recursive(CreatePublicationPage::class))
        ->toHaveKey(DispatchesEventSourcedMutations::class);
});

it('scopes publication resource access and queries by Photon authorizer document keys', function () {
    $blogPublicationId = createDraftPublicationFixture(slug: 'blog-visible', title: 'Blog title');
    $newsPublicationId = createDraftPublicationFixture(slug: 'news-hidden', title: 'News title', entityCode: 'news');
    $user = publicationRequestActor('user-3', 'Scoped Editor');

    $canCreateNothing = withPublicationRequestMutationAuthorizer(
        fn () => PublicationResource::canCreate(),
        static fn (string $documentKey): bool => false,
        $user,
    );

    $scopedVisibility = withPublicationRequestMutationAuthorizer(function (): array {
        return [
            'can_create' => PublicationResource::canCreate(),
            'can_edit_blog' => PublicationResource::canEdit(Publication::query()->where('entity_code', 'blog')->firstOrFail()),
            'can_edit_news' => PublicationResource::canEdit(Publication::query()->where('entity_code', 'news')->firstOrFail()),
            'visible_ids' => PublicationResource::getEloquentQuery()->pluck('id')->all(),
        ];
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog', $user);

    expect($canCreateNothing)->toBeFalse()
        ->and($scopedVisibility['can_create'])->toBeTrue()
        ->and($scopedVisibility['can_edit_blog'])->toBeTrue()
        ->and($scopedVisibility['can_edit_news'])->toBeFalse()
        ->and($scopedVisibility['visible_ids'])->toContain($blogPublicationId)
        ->and($scopedVisibility['visible_ids'])->not->toContain($newsPublicationId);
});

it('keeps staged publication preview slugs out of the live publication resource query', function () {
    $store = app(EventStore::class);
    $livePublicationId = createDraftPublicationFixture(slug: 'blog-live-visible', title: 'Blog title');
    $releaseId = (string) Str::uuid7();
    $user = publicationRequestActor('user-4', 'Release Scoped Editor');

    $store->append(
        Release::create('Resource isolation release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );
    $store->append(
        new PublicationDraftSaved(
            publicationId: $livePublicationId,
            slug: 'blog-release-hidden',
            payload: draftPayload([
                'en' => ['title' => 'Release preview', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
        ),
        PublicationAggregate::TYPE,
        $livePublicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $visibleSlugs = withPublicationRequestMutationAuthorizer(
        fn () => PublicationResource::getEloquentQuery()->pluck('slug')->all(),
        static fn (string $documentKey): bool => $documentKey === 'publications.blog',
        $user,
    );

    expect($visibleSlugs)->toContain('blog-live-visible')
        ->and($visibleSlugs)->not->toContain('blog-release-hidden');
});

it('describes publication conflicts with actor and changed field details', function () {
    $publicationId = createDraftPublicationFixture(slug: 'conflict-me', title: 'Исходный заголовок');
    $staleRecord = Publication::query()->findOrFail($publicationId);

    withPublicationMutationAccess(function () use ($publicationId): void {
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'ru' => ['title' => 'Чужая правка', 'excerpt' => 'Изменено', 'content' => ['type' => 'doc', 'content' => []]],
                'en' => ['title' => 'Remote edit', 'excerpt' => 'Changed elsewhere', 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
    }, 'PublicationTestUser:user-2|Editor Max');

    $exception = new ConcurrencyException(PublicationAggregate::TYPE, $publicationId, 1, 2);

    PublicationConflictPresenter::for($staleRecord, [
        'slug' => 'edited-slug',
        'ru' => ['title' => 'Моя правка'],
    ], $exception)->notify();

    $notifications = session()->get('filament.notifications', []);

    expect($notifications)->not->toBeEmpty()
        ->and($notifications[0]['title'] ?? null)->toBe('Публикация изменилась у другого редактора')
        ->and((string) ($notifications[0]['body'] ?? ''))->toContain('Editor Max')
        ->and((string) ($notifications[0]['body'] ?? ''))->toContain('en.title')
        ->and((string) ($notifications[0]['body'] ?? ''))->toContain('ru.title');
});

it('limits divergent actor lookup queries while presenting publication conflicts', function () {
    $publicationId = createDraftPublicationFixture(slug: 'bounded-actor-conflict', title: 'Initial');
    $staleRecord = Publication::query()->findOrFail($publicationId);
    $baselineEventId = publicationEventId($publicationId, PublicationCreated::class);

    expect($baselineEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($publicationId): void {
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Remote 1', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 1,
        ));
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Remote 2', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
        ));
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Remote 3', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 3,
        ));
    }, 'PublicationTestUser:user-7|Actor Limit');

    DB::flushQueryLog();
    DB::enableQueryLog();

    PublicationConflictPresenter::for(
        $staleRecord,
        ['en' => ['title' => 'Local title']],
        new ConcurrencyException(PublicationAggregate::TYPE, $publicationId, 1, 4),
        $baselineEventId,
        'draft',
    )->notify();

    $queries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(static fn (string $sql): bool => str_contains($sql, EventStore::TABLE));

    expect($queries->contains(static fn (string $sql): bool => str_contains(strtolower($sql), 'limit 2')))->toBeTrue();
});

/**
 * @param  array<string, array{title: string|null, excerpt: ?string, content: mixed}>  $locales
 * @return array<string, mixed>
 */
function draftPayload(array $locales): array
{
    return PublicationPayload::normalize([
        'locales' => $locales,
    ]);
}

function createDraftPublicationFixture(
    ?string $slug = null,
    string $title = 'Fixture',
    string $entityCode = 'blog',
): string {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId, $entityCode, $slug, $title): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: $entityCode,
            slug: $slug ?? 'fixture-'.Str::lower((string) Str::ulid()),
            payload: draftPayload([
                'en' => ['title' => $title, 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 0,
        ));
    });

    return $publicationId;
}

function publishFixturePublication(?string $slug = null): string
{
    $publicationId = createDraftPublicationFixture(slug: $slug ?? 'fixture-publication');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
    });

    return $publicationId;
}

function archiveFixturePublication(?string $slug = null): string
{
    $publicationId = publishFixturePublication($slug ?? 'fixture-archived');
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new ArchivePublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 2,
        ));
    });

    return $publicationId;
}

function staleResolvePublicationFixture(?string $slug = null): string
{
    $publicationId = createDraftPublicationFixture(slug: $slug ?? 'fixture-resolve');
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $store, $publicationId): void {
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: draftPayload([
                'en' => ['title' => 'Local draft title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
            ]),
            expectedAggregateVersion: 2,
        ));

        $publishedEventId = publicationEventId($publicationId, PublicationPublished::class);

        expect($publishedEventId)->not->toBeNull();

        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: (string) $publishedEventId,
            replacementPayload: [
                'payload' => draftPayload([
                    'en' => ['title' => 'Remote published title', 'excerpt' => null, 'content' => ['type' => 'doc', 'content' => []]],
                ]),
            ],
            reason: 'Seed a stale draft conflict',
            expectedAggregateVersion: 3,
        ));

        $store->append(
            new DraftMarkedStale(
                aggregateId: $publicationId,
                releaseId: 'request-test-'.$publicationId,
                staleSince: now('UTC')->toIso8601String(),
                releasedChangedPaths: ['en.title'],
            ),
            PublicationAggregate::TYPE,
            $publicationId,
            publicationAggregateVersion($publicationId),
        );
    });

    return $publicationId;
}

function publicationEventId(string $publicationId, string $eventType): ?string
{
    return DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->where('event_type', $eventType)
        ->orderBy('aggregate_version')
        ->value('event_id');
}

function publicationEventCount(string $publicationId): int
{
    return DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->count();
}

function publicationAggregateVersion(string $publicationId): int
{
    $version = DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->orderByDesc('recorded_at')
        ->orderByDesc('event_id')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

function latestPublicationEventRow(string $publicationId): object
{
    return DB::table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->orderByDesc('aggregate_version')
        ->orderByDesc('recorded_at')
        ->firstOrFail();
}

/**
 * @param  Closure(): void  $work
 * @return array{event_store_reads: int, snapshot_reads: int}
 */
function capturePublicationStateLoadCounts(Closure $work): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        expect($work)->toThrow(AuthorizationException::class);
    } finally {
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
    }

    return [
        'event_store_reads' => collect($queries)
            ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
                && str_contains((string) $query['query'], EventStore::TABLE))
            ->count(),
        'snapshot_reads' => collect($queries)
            ->filter(fn (array $query): bool => str_contains(strtolower((string) $query['query']), 'select')
                && str_contains((string) $query['query'], SnapshotStore::TABLE))
            ->count(),
    ];
}

/**
 * @param  array<string, mixed>  $plan
 * @return list<string>
 */
function flattenExplainPlanNodeTypes(array $plan): array
{
    $types = [];

    if (is_string($plan['Node Type'] ?? null)) {
        $types[] = $plan['Node Type'];
    }

    foreach (($plan['Plans'] ?? []) as $childPlan) {
        if (is_array($childPlan)) {
            array_push($types, ...flattenExplainPlanNodeTypes($childPlan));
        }
    }

    return $types;
}

/**
 * @param  array<string, mixed>  $plan
 * @return list<string>
 */
function flattenExplainPlanIndexNames(array $plan): array
{
    $indexNames = [];

    if (is_string($plan['Index Name'] ?? null)) {
        $indexNames[] = $plan['Index Name'];
    }

    foreach (($plan['Plans'] ?? []) as $childPlan) {
        if (is_array($childPlan)) {
            array_push($indexNames, ...flattenExplainPlanIndexNames($childPlan));
        }
    }

    return $indexNames;
}
