<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Photon\Filament\RootPlugin as PhotonFilamentRootPlugin;
use Init\Photon\Filament\Releases\PreviewModeToggle;
use Init\Photon\Filament\TimeTravel\AsOfToggle;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleasePublishManifest;
use Init\Photon\VersionedState\Releases\ReleasePublisher;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease as CancelReleaseCommand;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease as CreateReleaseCommand;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease as PublishReleaseCommand;
use Init\Photon\VersionedState\Releases\Commands\UpdateReleaseDetails as UpdateReleaseDetailsCommand;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationPayload;

function releaseManagementPayload(string $title, string $slug, ?string $excerpt = null): array
{
    return [
        'primary_locale' => 'en',
        'slug' => $slug,
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $excerpt,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        'meta' => [],
        'published_at' => null,
    ];
}

beforeEach(function (): void {
    app()->bind(ConnectionInterface::class, fn () => app(DatabaseManager::class)->connection());
});

function seedManagedPublication(EventStore $store, string $publicationId, string $slug = 'managed-publication'): void
{
    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: $slug,
            payload: releaseManagementPayload('Live draft', $slug),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
    );

    $store->append(
        new PublicationPublished(
            publicationId: $publicationId,
            payload: releaseManagementPayload('Live published', $slug),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
    );
}

it('registers the photon Filament plugin and maps release resource mutations to domain commands', function (): void {
    expect(collect(FilamentPluginRegistry::getPanelPlugins('admin'))
        ->contains(fn (object $plugin): bool => $plugin instanceof PhotonFilamentRootPlugin))->toBeTrue();

    $create = ReleaseResource::commandForCreate([
        'name' => 'Summer release',
        'depends_on_release_ids' => ['release-dependency'],
    ], 'release-1');

    $record = new ReleaseView([
        'id' => 'release-1',
        'name' => 'Summer release',
        'aggregate_version' => 3,
    ]);
    $record->exists = true;

    $update = ReleaseResource::commandForUpdate($record, [
        'name' => 'Summer release v2',
        'depends_on_release_ids' => ['release-dependency', 'release-two'],
        'expected_aggregate_version' => 3,
    ]);
    $delete = ReleaseResource::commandForDelete($record);

    expect($create)->toBeInstanceOf(CreateReleaseCommand::class)
        ->and($create->name)->toBe('Summer release')
        ->and($create->dependsOnReleaseIds)->toBe(['release-dependency'])
        ->and($update)->toBeInstanceOf(UpdateReleaseDetailsCommand::class)
        ->and($update->name)->toBe('Summer release v2')
        ->and($update->dependsOnReleaseIds)->toBe(['release-dependency', 'release-two'])
        ->and($delete)->toBeInstanceOf(CancelReleaseCommand::class)
        ->and($delete->expectedAggregateVersion)->toBe(3);
});

it('publishes staged publication state atomically and persists the release manifest', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'release-resource-publication');
    $store->append(Release::create('Publishable release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'release-resource-publication',
            payload: releaseManagementPayload('Release promoted title', 'release-resource-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $actor = publicationRequestActor();
    $manifest = withPublicationDocumentAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
        static fn (string $documentKey): bool => in_array($documentKey, ['releases', 'publications.blog'], true),
        $actor,
    );

    $release = ReleaseView::query()->findOrFail($releaseId);
    $publication = Publication::query()->findOrFail($publicationId);
    $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);

    expect($manifest->entries())->toHaveCount(1)
        ->and($manifest->entries()[0]->aggregateId)->toBe($publicationId)
        ->and($release->status)->toBe(Release::STATUS_PUBLISHED)
        ->and(is_array($release->published_manifest))->toBeTrue()
        ->and($release->published_manifest['entries'][0]['aggregate_id'] ?? null)->toBe($publicationId)
        ->and(PublicationPayload::title($publication->current_payload))->toBe('Release promoted title')
        ->and($publication->release_payload)->toBeNull()
        ->and(collect($liveEvents)->map(fn (object $event): string => $event::class)->all())->toContain(PublicationLivePromoted::class)
        ->and(collect($liveEvents)->first(fn (object $event): bool => $event instanceof PublicationLivePromoted)?->metadata->actor)->toBe(publicationActorString($actor));
});

it('dispatches publish through the command bus and returns the release manifest', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'command-bus-release-publication');
    $store->append(Release::create('Command bus release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'command-bus-release-publication',
            payload: releaseManagementPayload('Command bus promoted title', 'command-bus-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $manifest = withPublicationRequestMutationAuthorizer(
        fn (): mixed => $bus->dispatch(new PublishReleaseCommand(
            aggregateId: $releaseId,
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => in_array($documentKey, ['releases', 'publications.blog'], true),
        publicationRequestActor(),
    );

    expect($manifest)->toBeInstanceOf(ReleasePublishManifest::class)
        ->and($manifest->entries())->toHaveCount(1)
        ->and($manifest->entries()[0]->aggregateId)->toBe($publicationId)
        ->and(ReleaseView::query()->findOrFail($releaseId)->status)->toBe(Release::STATUS_PUBLISHED);
});

it('keeps release publishing atomic when dependencies are not yet published', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $dependencyId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'dependency-gated-publication');
    $store->append(Release::create('Dependency'), Release::TYPE, $dependencyId, expectedAggregateVersion: 0);
    $store->append(Release::create('Blocked release', [$dependencyId]), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'dependency-gated-publication',
            payload: releaseManagementPayload('Blocked release draft', 'dependency-gated-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    expect(fn () => withPublicationDocumentAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
        static fn (string $documentKey): bool => $documentKey === 'releases',
        publicationRequestActor(),
    ))->toThrow(LogicException::class);

    expect(ReleaseView::query()->findOrFail($releaseId)->status)->toBe(Release::STATUS_DRAFT)
        ->and(PublicationPayload::title(Publication::query()->findOrFail($publicationId)->current_payload))->toBe('Live published');
});

it('preserves active live drafts and marks them stale when a release publishes over the same publication', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'stale-live-draft-publication');
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'stale-live-draft-publication',
            payload: releaseManagementPayload('Live draft title', 'stale-live-draft-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 2,
    );
    $store->append(Release::create('Stale live draft release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'stale-live-draft-publication',
            payload: releaseManagementPayload('Release promoted title', 'stale-live-draft-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    withPublicationDocumentAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
        static fn (string $documentKey): bool => in_array($documentKey, ['releases', 'publications.blog'], true),
        publicationRequestActor(),
    );

    $publication = Publication::query()->findOrFail($publicationId);
    $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);

    expect(PublicationPayload::title($publication->current_payload))->toBe('Release promoted title')
        ->and(PublicationPayload::title($publication->draft_payload))->toBe('Live draft title')
        ->and($publication->draft_stale_since)->not->toBeNull()
        ->and(collect($liveEvents)->map(fn (object $event): string => $event::class)->all())->toContain(PublicationLivePromoted::class, DraftMarkedStale::class);
});

it('rebases a stale live draft after release publish instead of throwing a raw concurrency exception', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'stale-rebase-publication');

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: releaseManagementPayload('Live published', 'stale-rebase-publication', 'Local draft excerpt'),
            expectedAggregateVersion: 2,
            slug: 'stale-rebase-publication',
        ));
    });

    $draftVersion = (int) Publication::query()->findOrFail($publicationId)->draft_aggregate_version;

    $store->append(Release::create('Rebase release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'stale-rebase-publication',
            payload: releaseManagementPayload('Release promoted title', 'stale-rebase-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    withPublicationDocumentAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
        static fn (string $documentKey): bool => in_array($documentKey, ['releases', 'publications.blog'], true),
        publicationRequestActor(),
    );

    withPublicationMutationAccess(function () use ($bus, $publicationId, $draftVersion): void {
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: releaseManagementPayload('Live published', 'stale-rebase-publication', 'Local draft excerpt rebased'),
            expectedAggregateVersion: $draftVersion,
            slug: 'stale-rebase-publication',
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);

    expect(PublicationPayload::title($publication->current_payload))->toBe('Release promoted title')
        ->and(PublicationPayload::title($publication->draft_payload))->toBe('Release promoted title')
        ->and($publication->draft_payload['locales']['en']['excerpt'] ?? null)->toBe('Local draft excerpt rebased')
        ->and($publication->draft_stale_since)->toBeNull()
        ->and(collect($liveEvents)->map(fn (object $event): string => $event::class)->all())->toContain(DraftRebased::class);
});

it('rejects missing release dependencies during create and publish', function (): void {
    $bus = app(CommandBus::class);
    $missingDependencyId = (string) Str::uuid7();
    $createReleaseId = (string) Str::uuid7();
    $dependencyId = (string) Str::uuid7();
    $publishReleaseId = (string) Str::uuid7();

    expect(fn () => withPublicationRequestMutationAuthorizer(
        fn (): mixed => $bus->dispatch(new CreateReleaseCommand(
            aggregateId: $createReleaseId,
            name: 'Invalid dependency release',
            dependsOnReleaseIds: [$missingDependencyId],
        )),
        static fn (string $documentKey): bool => $documentKey === 'releases',
        publicationRequestActor(),
    ))->toThrow(LogicException::class, 'Release dependencies do not exist');

    withPublicationDocumentAccess(function () use ($bus, $dependencyId, $publishReleaseId): void {
        $bus->dispatch(new CreateReleaseCommand(
            aggregateId: $dependencyId,
            name: 'Dependency release',
            dependsOnReleaseIds: [],
        ));
        $bus->dispatch(new CreateReleaseCommand(
            aggregateId: $publishReleaseId,
            name: 'Publish dependency release',
            dependsOnReleaseIds: [$dependencyId],
        ));
    }, static fn (string $documentKey): bool => $documentKey === 'releases', publicationRequestActor());

    \Illuminate\Support\Facades\DB::table('releases')
        ->where('id', $dependencyId)
        ->delete();

    expect(fn () => withPublicationRequestMutationAuthorizer(
        fn (): mixed => $bus->dispatch(new PublishReleaseCommand(
            aggregateId: $publishReleaseId,
            expectedAggregateVersion: 1,
        )),
        static fn (string $documentKey): bool => $documentKey === 'releases',
        publicationRequestActor(),
    ))->toThrow(LogicException::class, 'missing: '.$dependencyId);
});

it('denies unauthorized release access in both Filament resource checks and command handlers', function (): void {
    $releaseId = (string) Str::uuid7();

    $canViewAny = withPublicationRequestMutationAuthorizer(
        fn (): bool => ReleaseResource::canViewAny(),
        static fn (string $documentKey): bool => false,
        publicationRequestActor(),
    );

    expect($canViewAny)->toBeFalse()
        ->and(fn () => withPublicationRequestMutationAuthorizer(
            fn (): mixed => app(CommandBus::class)->dispatch(new CreateReleaseCommand(
                aggregateId: $releaseId,
                name: 'Denied release',
                dependsOnReleaseIds: [],
            )),
            static fn (string $documentKey): bool => false,
            publicationRequestActor(),
        ))->toThrow(AuthorizationException::class, 'You are not allowed to manage releases.');
});

it('denies release publish when the actor cannot manage the touched publication entity', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'unauthorized-publish-publication');
    $store->append(Release::create('Unauthorized publish release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'unauthorized-publish-publication',
            payload: releaseManagementPayload('Unauthorized publish draft', 'unauthorized-publish-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    expect(fn () => withPublicationDocumentAccess(
        fn (): mixed => app(ReleasePublisher::class)->publish($releaseId, 1),
        static fn (string $documentKey): bool => $documentKey === 'releases',
        publicationRequestActor(),
    ))->toThrow(AuthorizationException::class, 'You are not allowed to manage publications.');
});

it('routes publication draft saves into the release stream when preview mode is active', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'preview-mode-publication');
    $store->append(Release::create('Preview mode release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'preview-mode-publication',
            payload: releaseManagementPayload('Release preview title', 'preview-mode-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $request = Request::create('/publication-edit', 'GET', [PreviewModeToggle::QUERY_KEY => $releaseId]);
    app()->instance('request', $request);
    app()->instance(Request::class, $request);

    $record = Publication::query()
        ->withReleasePlaceholders()
        ->findOrFail($publicationId);
    $command = PublicationResource::commandForUpdate($record, [
        'slug' => 'preview-mode-publication',
        'en' => [
            'title' => 'Saved back to release',
            'excerpt' => null,
            'content' => ['type' => 'doc', 'content' => []],
        ],
        'expected_aggregate_version' => 1,
        '_photon_resolved_release_id' => $releaseId,
    ]);

    withPublicationDocumentAccess(function () use ($store, $publicationId, $releaseId, $command): void {
        app(\Init\Photon\VersionedState\CommandBus::class)->dispatch($command);

        $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, PublicationAggregate::TYPE, $publicationId), false);
        $latestReleaseDraft = array_values(array_filter(
            $releaseEvents,
            static fn (object $event): bool => $event instanceof PublicationDraftSaved,
        ));
        $latestReleaseDraft = end($latestReleaseDraft);

        expect($latestReleaseDraft)->toBeInstanceOf(PublicationDraftSaved::class)
            ->and(PublicationPayload::title($latestReleaseDraft->payload))->toBe('Saved back to release')
            ->and(PublicationPayload::title(Publication::query()->findOrFail($publicationId)->current_payload))->toBe('Live published');
    }, static fn (string $documentKey): bool => in_array($documentKey, ['publications', 'publications.blog', 'releases'], true), publicationRequestActor());

    expect($command)->toBeInstanceOf(SavePublicationDraft::class)
        ->and($command->releaseId)->toBe($releaseId);
});

it('falls back to the live publication stream when the requested release has no usable preview row', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $otherPublicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'fallback-live-publication');
    seedManagedPublication($store, $otherPublicationId, 'fallback-release-publication');
    $store->append(Release::create('Fallback release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $otherPublicationId,
            slug: 'fallback-release-publication',
            payload: releaseManagementPayload('Other release draft', 'fallback-release-publication'),
        ),
        PublicationAggregate::TYPE,
        $otherPublicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    withPublicationDocumentAccess(function () use ($store, $publicationId, $releaseId): void {
        $request = Request::create('/publication-edit', 'GET', [PreviewModeToggle::QUERY_KEY => $releaseId]);
        app()->instance('request', $request);
        app()->instance(Request::class, $request);

        $page = new class extends \Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication
        {
            public function resolveRecordForTest(int|string $key): Publication
            {
                /** @var Publication $record */
                $record = $this->resolveRecord($key);

                return $record;
            }

            /**
             * @param  array<string, mixed>  $data
             * @return array<string, mixed>
             */
            public function mutateFormDataBeforeSaveForTest(array $data): array
            {
                return $this->mutateFormDataBeforeSave($data);
            }
        };

        $record = $page->resolveRecordForTest($publicationId);

        expect($page->photonResolvedReleaseKnown)->toBeTrue()
            ->and($record->release_payload)->toBeNull();

        $data = $page->mutateFormDataBeforeSaveForTest([
            'slug' => 'fallback-live-publication',
            'en' => [
                'title' => 'Saved to live draft',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
            'expected_aggregate_version' => 2,
        ]);

        expect(array_key_exists('_photon_resolved_release_id', $data))->toBeTrue()
            ->and($data['_photon_resolved_release_id'])->toBeNull();

        $command = PublicationResource::commandForUpdate($record, $data);

        app(CommandBus::class)->dispatch($command);

        $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, PublicationAggregate::TYPE, $publicationId), false);
        $liveEvents = iterator_to_array($store->loadStream(PublicationAggregate::TYPE, $publicationId), false);
        $latestLiveDraft = collect($liveEvents)
            ->filter(static fn (object $event): bool => $event instanceof PublicationDraftSaved)
            ->last();

        expect($releaseEvents)->toHaveCount(0)
            ->and($latestLiveDraft)->toBeInstanceOf(PublicationDraftSaved::class)
            ->and(PublicationPayload::title($latestLiveDraft->payload))->toBe('Saved to live draft');
    }, static fn (string $documentKey): bool => in_array($documentKey, ['publications', 'publications.blog', 'releases'], true), publicationRequestActor());
});

it('rejects unauthorized release preview reads and release-scoped saves', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedManagedPublication($store, $publicationId, 'unauthorized-preview-publication');
    $store->append(Release::create('Unauthorized preview release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new PublicationDraftSaved(
            publicationId: $publicationId,
            slug: 'unauthorized-preview-publication',
            payload: releaseManagementPayload('Unauthorized preview title', 'unauthorized-preview-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    expect(fn () => withPublicationDocumentAccess(function () use ($publicationId, $releaseId): void {
        $request = Request::create('/publication-edit', 'GET', [PreviewModeToggle::QUERY_KEY => $releaseId]);
        app()->instance('request', $request);
        app()->instance(Request::class, $request);

        $page = new class extends \Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication
        {
            public function resolveRecordForTest(int|string $key): Publication
            {
                /** @var Publication $record */
                $record = $this->resolveRecord($key);

                return $record;
            }
        };

        $page->resolveRecordForTest($publicationId);
    }, static fn (string $documentKey): bool => in_array($documentKey, ['publications', 'publications.blog'], true), publicationRequestActor()))
        ->toThrow(AuthorizationException::class, 'You are not allowed to manage releases.');

    expect(fn () => withPublicationDocumentAccess(
        fn (): mixed => app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: releaseManagementPayload('Rejected save', 'unauthorized-preview-publication'),
            expectedAggregateVersion: 1,
            slug: 'unauthorized-preview-publication',
            releaseId: $releaseId,
        )),
        static fn (string $documentKey): bool => in_array($documentKey, ['publications', 'publications.blog'], true),
        publicationRequestActor(),
    ))->toThrow(AuthorizationException::class, 'You are not allowed to manage releases.');
});

it('resolves publication history through photonAsOf and hides mutation actions', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $asOf = '2026-05-11T10:00:30.000000Z';

    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'historical-publication',
            payload: releaseManagementPayload('Historical draft', 'historical-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
        ),
    );
    $store->append(
        new PublicationPublished(
            publicationId: $publicationId,
            payload: releaseManagementPayload('Historical published', 'historical-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:01:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:01:00.000000', new \DateTimeZone('UTC')),
        ),
    );

    withPublicationDocumentAccess(function () use ($publicationId, $asOf): void {
        $request = Request::create('/publication-edit', 'GET', [AsOfToggle::QUERY_KEY => $asOf]);
        app()->instance('request', $request);
        app()->instance(Request::class, $request);

        $page = new class extends \Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication
        {
            public function resolveRecordForTest(int|string $key): Publication
            {
                /** @var Publication $record */
                $record = $this->resolveRecord($key);

                return $record;
            }

            public function headerActionsForTest(): array
            {
                return $this->getHeaderActions();
            }

            public function formActionsForTest(): array
            {
                return $this->getFormActions();
            }
        };

        $record = $page->resolveRecordForTest($publicationId);

        expect(PublicationPayload::title($record->draft_payload))->toBe('Historical draft')
            ->and($record->current_payload)->toBeNull()
            ->and($page->headerActionsForTest())->toBe([])
            ->and($page->formActionsForTest())->toBe([]);
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog', publicationRequestActor());
});

it('synthesizes a historical publication record when the live projection row has been deleted', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $asOf = '2026-05-11T10:05:30.000000Z';

    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'deleted-historical-publication',
            payload: releaseManagementPayload('Deleted draft', 'deleted-historical-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
        ),
    );
    $store->append(
        new PublicationDeleted(publicationId: $publicationId),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:05:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:05:00.000000', new \DateTimeZone('UTC')),
        ),
    );

    expect(Publication::query()->withReleasePlaceholders()->find($publicationId))->toBeNull();

    withPublicationDocumentAccess(function () use ($publicationId, $asOf): void {
        $request = Request::create('/publication-edit', 'GET', [AsOfToggle::QUERY_KEY => $asOf]);
        app()->instance('request', $request);
        app()->instance(Request::class, $request);

        $record = app(PublicationEventQuery::class)->editorAsOf(
            $publicationId,
            new \DateTimeImmutable($asOf, new \DateTimeZone('UTC')),
        );

        expect($record['unavailable'])->toBeFalse()
            ->and($record['record'])->toBeInstanceOf(Publication::class)
            ->and((string) $record['record']?->getKey())->toBe($publicationId)
            ->and($record['record']?->current_payload)->toBeNull()
            ->and($record['record']?->draft_payload)->toBeNull();
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog', publicationRequestActor());
});

it('rejects direct historical update attempts before any publication command is built', function (): void {
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $asOf = '2026-05-11T10:00:30.000000Z';

    $store->append(
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'read-only-historical-publication',
            payload: releaseManagementPayload('Historical draft', 'read-only-historical-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 0,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:00:00.000000', new \DateTimeZone('UTC')),
        ),
    );
    $store->append(
        new PublicationPublished(
            publicationId: $publicationId,
            payload: releaseManagementPayload('Historical published', 'read-only-historical-publication'),
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        expectedAggregateVersion: 1,
        context: new AppendContext(
            effectiveAt: new \DateTimeImmutable('2026-05-11 10:01:00.000000', new \DateTimeZone('UTC')),
            recordedAt: new \DateTimeImmutable('2026-05-11 10:01:00.000000', new \DateTimeZone('UTC')),
        ),
    );

    withPublicationDocumentAccess(function () use ($publicationId, $asOf): void {
        $request = Request::create('/publication-edit', 'GET', [AsOfToggle::QUERY_KEY => $asOf]);
        app()->instance('request', $request);
        app()->instance(Request::class, $request);

        $page = new class extends \Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication
        {
            public function resolveRecordForTest(int|string $key): Publication
            {
                /** @var Publication $record */
                $record = $this->resolveRecord($key);

                return $record;
            }

            public function handleRecordUpdateForTest(Publication $record, array $data): Publication
            {
                /** @var Publication $updated */
                $updated = $this->handleRecordUpdate($record, $data);

                return $updated;
            }
        };

        $record = $page->resolveRecordForTest($publicationId);

        expect(fn () => $page->handleRecordUpdateForTest($record, [
            'slug' => 'read-only-historical-publication',
            'en' => [
                'title' => 'Should not save',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ]))->toThrow(LogicException::class, 'Historical publication mode is read-only.');
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog', publicationRequestActor());
});
