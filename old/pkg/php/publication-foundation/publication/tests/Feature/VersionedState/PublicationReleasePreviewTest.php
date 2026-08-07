<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Models\Publication;
use Init\Publication\Releases\PublicationReleasePreviewDriver;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationEventQuery;

function releasePreviewPayload(string $title, string $slug = 'release-preview'): array
{
    return [
        'primary_locale' => 'en',
        'slug' => $slug,
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        'meta' => [],
        'published_at' => null,
    ];
}

function createPublishedPublicationFixture(EventStore $store, string $publicationId, string $slug = 'live-publication'): void
{
    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: $slug,
            payload: releasePreviewPayload('Live draft', $slug),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
    );

    $store->append(
        new PublicationPublished(
            publicationId: $publicationId,
            payload: releasePreviewPayload('Live published', $slug),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
    );
}

it('registers publication release preview support and migrates the preview columns', function (): void {
    $registry = app(DraftAwareProjectionRegistry::class);

    expect(Schema::hasColumn('publications', 'release_payload'))->toBeTrue()
        ->and(Schema::hasColumn('publications', 'release_aggregate_version'))->toBeTrue()
        ->and($registry->releasePreviewFor(PublicationAggregate::TYPE)?->driverClass)->toBe(PublicationReleasePreviewDriver::class);

    Artisan::call('migrate:rollback', [
        '--path' => realpath(__DIR__.'/../../../database/migrations'),
        '--realpath' => true,
        '--force' => true,
    ]);

    expect(Schema::hasTable('publications'))->toBeFalse();

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect(Schema::hasColumn('publications', 'release_payload'))->toBeTrue()
        ->and(Schema::hasColumn('publications', 'release_aggregate_version'))->toBeTrue();
});

it('projects staged publication events into release preview columns without mutating live payload', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId);
    $store->append(Release::create('Preview release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'release-publication',
            payload: releasePreviewPayload('Release draft A', 'release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'release-publication',
            payload: releasePreviewPayload('Release draft B', 'release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
        context: new AppendContext(releaseId: $releaseId),
    );

    $publication = Publication::query()
        ->withReleasePlaceholders()
        ->findOrFail($publicationId);
    $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);
    $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, PublicationAggregate::TYPE, $publicationId), false);

    expect($publication->current_payload['locales']['en']['title'])->toBe('Live published')
        ->and($publication->release_payload['release_id'])->toBe($releaseId)
        ->and($publication->release_payload['payload']['locales']['en']['title'])->toBe('Release draft B')
        ->and($publication->release_aggregate_version)->toBe(4)
        ->and(DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->value('version'))->toBe(2)
        ->and($liveEvents)->toHaveCount(2)
        ->and($releaseEvents)->toHaveCount(2)
        ->and(ReleaseContentsProjection::query()
            ->where('release_id', $releaseId)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->count())->toBe(1);
});

it('marks active drafts stale when a release changes fields after the draft base', function (): void {
    $store = app(EventStore::class);
    $detector = app(StaleDraftDetector::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'live-publication',
            payload: releasePreviewPayload('Local draft title', 'live-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 2,
    );
    $store->append(Release::create('Draft stale release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'live-publication',
            payload: releasePreviewPayload('Release title', 'live-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $detector->markReleaseImpact($releaseId, [
        ReleasedAggregate::from(PublicationAggregate::TYPE, $publicationId),
    ]);

    $publication = Publication::query()->findOrFail($publicationId);
    $eventTypes = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->map(fn (object $event): string => $event::class)
        ->all();

    expect($publication->draft_stale_since)->not->toBeNull()
        ->and($eventTypes)->toContain(DraftMarkedStale::class);
});

it('returns context-aware publication editor state for draft and current surfaces', function (): void {
    $store = app(EventStore::class);
    $query = app(PublicationEventQuery::class);
    $draftPublicationId = (string) Str::uuid7();
    $currentPublicationId = (string) Str::uuid7();

    $store->append(
        new PublicationCreated(
            publicationId: $draftPublicationId,
            entityCode: 'blog',
            slug: 'draft-editor-state-publication',
            payload: releasePreviewPayload('Draft editor state title', 'draft-editor-state-publication'),
        ),
        PublicationAggregate::TYPE,
        $draftPublicationId,
        expectedAggregateVersion: 0,
    );
    createPublishedPublicationFixture($store, $currentPublicationId, 'current-editor-state-publication');

    $draftRecord = Publication::query()->findOrFail($draftPublicationId);
    $currentRecord = Publication::query()->findOrFail($currentPublicationId);
    $draftState = $query->editorState($draftRecord, surface: 'draft');
    $currentState = $query->editorState($currentRecord, surface: 'current');

    expect($draftState['expected_aggregate_version'])->toBe((int) $draftRecord->draft_aggregate_version)
        ->and($draftState['comparison_surface'])->toBe('draft')
        ->and($draftState['version_context'])->toBe('draft')
        ->and($draftState['baseline_event_id'])->not->toBeNull()
        ->and($currentState['expected_aggregate_version'])->toBe((int) $currentRecord->current_aggregate_version)
        ->and($currentState['comparison_surface'])->toBe('published')
        ->and($currentState['version_context'])->toBe('current')
        ->and($currentState['baseline_event_id'])->not->toBeNull();
});

it('returns release editor state from release_aggregate_versions and stores it for hidden-field reuse', function (): void {
    $store = app(EventStore::class);
    $query = app(PublicationEventQuery::class);
    $formState = app(EventSourcedFormState::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId, 'editor-state-release');
    $store->append(Release::create('Editor state release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $stagedDraft = new PublicationDraftSaved(
        publicationId: $publicationId,
        slug: 'editor-state-release',
        payload: releasePreviewPayload('Release draft title', 'editor-state-release'),
    );

    $store->append(
        $stagedDraft,
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $record = Publication::query()
        ->withReleasePlaceholders()
        ->findOrFail($publicationId);
    $state = $query->editorState($record, surface: 'release', releaseId: $releaseId);
    $baseline = $query->stateAtEvent($publicationId, (string) $state['baseline_event_id'], 'release');
    $component = new class
    {
        /** @var array<string, mixed> */
        public array $photonEventSourcedFormState = [];
    };

    $stored = $formState->storeExpectedAggregateVersion(
        $component,
        $record,
        (int) $state['expected_aggregate_version'],
        metadata: $state,
    );

    expect($state['expected_aggregate_version'])->toBe(1)
        ->and($state['comparison_surface'])->toBe('release')
        ->and($state['version_context'])->toBe('release')
        ->and($state['release_id'])->toBe($releaseId)
        ->and($state['baseline_event_id'])->toBe($stagedDraft->eventId)
        ->and($baseline['payload']['locales']['en']['title'])->toBe('Release draft title')
        ->and($query->payloadFromRecord($record, 'release')['locales']['en']['title'])->toBe('Release draft title')
        ->and($stored)->toBe(1)
        ->and($formState->expectedAggregateVersion($component))->toBe(1)
        ->and($formState->metadata($component)['version_context'])->toBe('release');
});

it('projects release-scoped publication creation into preview-only publication rows', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(
        Release::create('Release-created publication'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'release-created-publication',
            payload: releasePreviewPayload('Created inside release', 'release-created-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $publication = Publication::query()
        ->withReleasePlaceholders()
        ->findOrFail($publicationId);
    $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);
    $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, PublicationAggregate::TYPE, $publicationId), false);

    expect(Publication::query()->find($publicationId))->toBeNull()
        ->and($publication->slug)->toBe('__release_preview__:'.$publicationId)
        ->and($publication->entity_code)->toBe('blog')
        ->and($publication->current_payload)->toBeNull()
        ->and($publication->draft_payload)->toBeNull()
        ->and($publication->release_payload['release_id'])->toBe($releaseId)
        ->and($publication->release_payload['payload']['locales']['en']['title'])->toBe('Created inside release')
        ->and($publication->release_aggregate_version)->toBe(1)
        ->and(app(PublicationAggregateHydrator::class)->resolveEntityCode($publicationId))->toBeNull()
        ->and(DB::table('publication_entity_scopes')->where('publication_id', $publicationId)->count())->toBe(0)
        ->and(Publication::query()->where('entity_code', 'blog')->where('slug', 'release-created-publication')->count())->toBe(0)
        ->and($liveEvents)->toHaveCount(0)
        ->and($releaseEvents)->toHaveCount(1)
        ->and(ReleaseContentsProjection::query()
            ->where('release_id', $releaseId)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->count())->toBe(1);
});

it('cleans publication release preview state when the release is cancelled or published', function (string $terminalAction): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId, 'cleanup-publication');
    $store->append(Release::create('Cleanup release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'cleanup-publication',
            payload: releasePreviewPayload('Cleanup release draft', 'cleanup-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    if ($terminalAction === 'cancel') {
        $store->append($release->cancel('stop'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);
    } else {
        $store->append($release->publish(), Release::TYPE, $releaseId, expectedAggregateVersion: 1);
    }

    $publication = Publication::query()->findOrFail($publicationId);

    expect($publication->release_payload)->toBeNull()
        ->and($publication->release_aggregate_version)->toBeNull()
        ->and(DB::table('release_aggregate_versions')->where('release_id', $releaseId)->count())->toBe(0)
        ->and(ReleaseContentsProjection::query()->where('release_id', $releaseId)->count())->toBe(0);
})->with(['cancel', 'publish']);

it('removes preview-only publication rows when a release-created publication is cancelled or published', function (string $terminalAction): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Preview-only cleanup'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'preview-only-cleanup',
            payload: releasePreviewPayload('Preview-only cleanup', 'preview-only-cleanup'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    if ($terminalAction === 'cancel') {
        $store->append($release->cancel('stop'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);
    } else {
        $store->append($release->publish(), Release::TYPE, $releaseId, expectedAggregateVersion: 1);
    }

    expect(Publication::query()->find($publicationId))->toBeNull()
        ->and(Publication::query()->withReleasePlaceholders()->find($publicationId))->toBeNull()
        ->and(DB::table('publication_entity_scopes')->where('publication_id', $publicationId)->count())->toBe(0)
        ->and(ReleaseContentsProjection::query()->where('release_id', $releaseId)->count())->toBe(0);
})->with(['cancel', 'publish']);

it('reuses a release-created placeholder row when the same publication id materializes live', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Materialization release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'preview-materialization',
            payload: releasePreviewPayload('Preview materialization', 'preview-materialization'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'live-materialization',
            payload: releasePreviewPayload('Live materialization', 'live-materialization'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
    );

    $publication = Publication::query()->findOrFail($publicationId);

    expect(DB::table('publications')->where('id', $publicationId)->count())->toBe(1)
        ->and(DB::table('publication_entity_scopes')->where('publication_id', $publicationId)->value('entity_code'))->toBe('blog')
        ->and($publication->slug)->toBe('live-materialization')
        ->and($publication->draft_payload['locales']['en']['title'])->toBe('Live materialization')
        ->and($publication->release_payload['release_id'])->toBe($releaseId);
});

it('keeps live publication history queries blind to staged release events', function (): void {
    $store = app(EventStore::class);
    $history = app(PublicationEventQuery::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId, 'history-live-publication');
    $store->append(
        Release::create('History isolation release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    $stagedEvent = new PublicationDraftSaved(
        publicationId: $publicationId,
        slug: 'history-release-publication',
        payload: releasePreviewPayload('History preview only', 'history-release-publication'),
    );

    $store->append(
        $stagedEvent,
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $latestLiveEventId = $history->latestEventId($publicationId);
    $historyRows = $history->historyRows($publicationId, 10);
    $correctableEvents = $history->correctableEvents($publicationId, limit: 10);
    $restorable = $history->restorableRevision($publicationId, $latestLiveEventId ?? '');

    expect($history->latestAggregateVersion($publicationId))->toBe(2)
        ->and($latestLiveEventId)->not->toBeNull()
        ->and(collect($historyRows)->pluck('event_type')->all())->toBe([
            PublicationPublished::class,
            PublicationCreated::class,
        ])
        ->and(collect($historyRows)->pluck('event_id')->all())->not->toContain($stagedEvent->eventId)
        ->and(collect($correctableEvents)->pluck('event_type')->all())->toBe([
            PublicationPublished::class,
            PublicationCreated::class,
        ])
        ->and(collect($correctableEvents)->pluck('event_id')->all())->not->toContain($stagedEvent->eventId)
        ->and($restorable)->not->toBeNull()
        ->and($restorable['event_type'])->toBe(PublicationPublished::class);
});

it('replaces the cached preview when another release stages the same publication while keeping release contents scoped by release id', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $firstReleaseId = (string) Str::uuid7();
    $secondReleaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId, 'competing-release-publication');
    $store->append(Release::create('First release'), Release::TYPE, $firstReleaseId, expectedAggregateVersion: 0);
    $store->append(Release::create('Second release'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 0);

    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'competing-release-publication',
            payload: releasePreviewPayload('First release draft', 'competing-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $firstReleaseId),
    );

    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'competing-release-publication',
            payload: releasePreviewPayload('Second release draft', 'competing-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $secondReleaseId),
    );

    $publication = Publication::query()->findOrFail($publicationId);
    $firstRelease = Release::reconstitute($store->loadStream(Release::TYPE, $firstReleaseId));

    expect($publication->release_payload['release_id'])->toBe($secondReleaseId)
        ->and($publication->release_payload['payload']['locales']['en']['title'])->toBe('Second release draft')
        ->and($publication->release_aggregate_version)->toBe(3)
        ->and(ReleaseContentsProjection::query()->where('release_id', $firstReleaseId)->count())->toBe(1)
        ->and(ReleaseContentsProjection::query()->where('release_id', $secondReleaseId)->count())->toBe(1);

    $store->append($firstRelease->cancel('stop'), Release::TYPE, $firstReleaseId, expectedAggregateVersion: 1);

    $publication->refresh();

    expect($publication->release_payload['release_id'])->toBe($secondReleaseId)
        ->and(ReleaseContentsProjection::query()->where('release_id', $firstReleaseId)->count())->toBe(0)
        ->and(ReleaseContentsProjection::query()->where('release_id', $secondReleaseId)->count())->toBe(1);
});

it('rebuilds the cached preview from the surviving older release when the newer cached release terminates', function (string $terminalAction): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $firstReleaseId = (string) Str::uuid7();
    $secondReleaseId = (string) Str::uuid7();

    createPublishedPublicationFixture($store, $publicationId, 'surviving-release-publication');
    $store->append(Release::create('First release'), Release::TYPE, $firstReleaseId, expectedAggregateVersion: 0);
    $store->append(Release::create('Second release'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 0);

    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'surviving-release-publication',
            payload: releasePreviewPayload('First release draft', 'surviving-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $firstReleaseId),
    );
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'surviving-release-publication',
            payload: releasePreviewPayload('Second release draft', 'surviving-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $secondReleaseId),
    );

    $secondRelease = Release::reconstitute($store->loadStream(Release::TYPE, $secondReleaseId));

    if ($terminalAction === 'cancel') {
        $store->append($secondRelease->cancel('stop'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 1);
    } else {
        $store->append($secondRelease->publish(), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 1);
    }

    $publication = Publication::query()->findOrFail($publicationId);

    expect($publication->release_payload['release_id'])->toBe($firstReleaseId)
        ->and($publication->release_payload['payload']['locales']['en']['title'])->toBe('First release draft')
        ->and($publication->release_aggregate_version)->toBe(3)
        ->and(ReleaseContentsProjection::query()->where('release_id', $firstReleaseId)->count())->toBe(1)
        ->and(ReleaseContentsProjection::query()->where('release_id', $secondReleaseId)->count())->toBe(0);
})->with(['cancel', 'publish']);

it('rejects staged publication events for missing and terminal releases', function (string $state, string $message): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    if ($state !== 'missing') {
        $store->append(
            Release::create('Guarded publication release'),
            Release::TYPE,
            $releaseId,
            expectedAggregateVersion: 0,
        );

        $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

        $store->append(
            $state === 'cancelled' ? $release->cancel('stop') : $release->publish(),
            Release::TYPE,
            $releaseId,
            expectedAggregateVersion: 1,
        );
    }

    expect(function () use ($store, $publicationId, $releaseId): void {
        $store->append(
            new PublicationCreated(
                publicationId: $publicationId,
                entityCode: 'blog',
                slug: 'guarded-release-publication',
                payload: releasePreviewPayload('Guarded release publication', 'guarded-release-publication'),
            ),
            PublicationAggregate::TYPE,
            $publicationId,
            expectedAggregateVersion: 0,
            context: new AppendContext(releaseId: $releaseId),
        );
    })->toThrow(LogicException::class, $message);
})->with([
    'missing' => ['missing', 'Cannot append staged events to missing release'],
    'cancelled' => ['cancelled', 'Cannot append staged events to cancelled release'],
    'published' => ['published', 'Cannot append staged events to published release'],
]);
