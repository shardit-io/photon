<?php

use App\Models\User;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Filament\Notifications\Livewire\Notifications as FilamentNotifications;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\RevisionHistory;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('keeps editor input and expected aggregate version when a stale publication save conflicts', function (): void {
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return Auth::user() !== null && in_array($documentKey, ['publications', 'publications.blog'], true);
        }
    });

    app()->bind(PhotonMutationAccess::class, static function (): PhotonMutationAccess {
        return new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                if (! in_array($documentKey, ['publications', 'publications.blog'], true)) {
                    throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
                }

                $actor = CurrentActorResolver::standardize(Auth::user());

                if ($actor === null) {
                    throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
                }

                return $actor;
            }
        };
    });

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor);

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $component = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertFormSet([
            'slug' => 'conflict-fixture',
            'en.title' => 'Initial title',
        ]);

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Remote title', 'Remote excerpt'),
        expectedAggregateVersion: 1,
        slug: 'remote-title',
    ));

    authenticatePublicationActor($editor);

    $component
        ->set('data.slug', 'my-local-slug')
        ->set('data.en.title', 'My local title')
        ->set('data.en.excerpt', 'My local excerpt')
        ->set('data.ru.title', 'Локальный заголовок')
        ->call('save')
        ->assertHasNoFormErrors();

    $component
        ->assertSet('data.en.title', 'My local title')
        ->assertSet('data.en.excerpt', 'My local excerpt')
        ->assertSet('data.ru.title', 'Локальный заголовок')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['title'] ?? null)->toBe('Публикация изменилась у другого редактора')
        ->and($notification['body'] ?? null)->toContain('slug')
        ->and($notification['body'] ?? null)->toContain('en.title')
        ->and(Publication::query()->findOrFail($publicationId)->slug)->toBe('remote-title');
});

it('keeps the original visible baseline when a correction is appended before the conflicting mutation', function (): void {
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return Auth::user() !== null && in_array($documentKey, ['publications', 'publications.blog'], true);
        }
    });

    app()->bind(PhotonMutationAccess::class, static function (): PhotonMutationAccess {
        return new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                if (! in_array($documentKey, ['publications', 'publications.blog'], true)) {
                    throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
                }

                $actor = CurrentActorResolver::standardize(Auth::user());

                if ($actor === null) {
                    throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
                }

                return $actor;
            }
        };
    });

    $editor = makePublicationAdminUser();
    $corrector = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor);
    $createdEventId = publicationEventIdFor($publicationId, PublicationCreated::class);

    expect($createdEventId)->not->toBeNull();

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $component = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.metadata.baseline_event_id', $createdEventId);

    authenticatePublicationActor($corrector);
    app(CommandBus::class)->dispatch(new CorrectPublicationEvent(
        aggregateId: $publicationId,
        correctedEventId: $createdEventId,
        replacementPayload: [
            'payload' => publicationDraftPayload('Initial title', 'Corrected remotely before publish'),
        ],
        reason: 'Fix the excerpt before another editor saves',
        expectedAggregateVersion: 1,
    ));

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Initial title', 'Corrected remotely before publish'),
        expectedAggregateVersion: 1,
        slug: 'remote-slug-after-correction',
    ));

    authenticatePublicationActor($editor);

    $component
        ->set('data.slug', 'local-after-correction')
        ->set('data.en.title', 'Local title')
        ->set('data.en.excerpt', 'Local excerpt')
        ->set('data.ru.title', 'Локальный заголовок после correction')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.en.excerpt', 'Local excerpt');

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['body'] ?? null)->toContain('en.excerpt')
        ->and($notification['body'] ?? null)->toContain('slug')
        ->and(Publication::query()->findOrFail($publicationId)->slug)->toBe('remote-slug-after-correction');
});

it('describes published draft conflicts from the draft surface instead of the published snapshot', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $slugSeed = Str::lower((string) Str::ulid());
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'published-draft-baseline-'.$slugSeed);

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    seedPublishedDraftState(
        $publicationId,
        'pending-draft-baseline-'.$slugSeed,
        publicationDraftPayload('Pending draft title', 'Pending draft excerpt'),
    );

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $component = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 3)
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.metadata.comparison_surface', 'draft');

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Remote draft title', 'Remote draft excerpt'),
        expectedAggregateVersion: 3,
        slug: 'remote-draft-change-'.$slugSeed,
    ));

    authenticatePublicationActor($editor);

    $component
        ->set('data.slug', 'local-draft-change')
        ->set('data.en.title', 'Local draft title')
        ->set('data.en.excerpt', 'Local draft excerpt')
        ->set('data.ru.title', 'Локальный черновик')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.en.title', 'Local draft title')
        ->assertSet('data.en.excerpt', 'Local draft excerpt');

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['body'] ?? null)->toContain('slug')
        ->and($notification['body'] ?? null)->toContain('en.title')
        ->and($notification['body'] ?? null)->toContain('en.excerpt')
        ->and(Publication::query()->findOrFail($publicationId)->slug)->toBe('remote-draft-change-'.$slugSeed);
});

it('rejects client attempts to overwrite the preserved expected aggregate version', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'locked-version');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $component = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    expect(fn () => $component->set(
        'photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version',
        99,
    ))->toThrow(CannotUpdateLockedPropertyException::class);

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Remote lock test', 'Remote lock excerpt'),
        expectedAggregateVersion: 1,
    ));

    authenticatePublicationActor($editor);

    $component
        ->set('data.en.title', 'Local lock test')
        ->set('data.ru.title', 'Локальный lock test')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['title'] ?? null)->toBe('Публикация изменилась у другого редактора')
        ->and(Publication::query()->findOrFail($publicationId)->title)->toBe('Remote lock test');
});

it('renders the real draft and published editor surfaces without an editable lifecycle field', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'surface-check-'.Str::lower((string) Str::ulid()));

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    seedPublishedDraftState(
        $publicationId,
        'surface-check-draft',
        publicationDraftPayload('Draft tab title', 'Draft tab excerpt'),
    );

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertSee('Published snapshot')
        ->assertFormFieldDoesNotExist('status')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 3);
});

it('hides the published surface on draft-only records and keeps the form lifecycle-neutral', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'draft-only-surface');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertDontSee('Published snapshot')
        ->assertFormFieldDoesNotExist('status')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);
});

it('denies mounting the edit page for publications outside the allowed entity scope', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.news', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $newsPublicationId = createEventSourcedPublicationFixture($editor, entityCode: 'news', slug: 'scoped-news');

    bindScopedPublicationAccess(['publications.blog']);
    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(fn () => Livewire::test(EditPublication::class, ['record' => $newsPublicationId]))
        ->toThrow(ModelNotFoundException::class);
});

it('denies mounting the revision history page for publications outside the allowed entity scope', function (): void {
    bindScopedPublicationAccess(['publications', 'publications.news', 'publications.blog']);

    $editor = makePublicationAdminUser();
    $newsPublicationId = createEventSourcedPublicationFixture($editor, entityCode: 'news', slug: 'history-scoped-news');

    bindScopedPublicationAccess(['publications.blog']);
    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(fn () => Livewire::test(RevisionHistory::class, ['record' => $newsPublicationId]))
        ->toThrow(ModelNotFoundException::class);
});

it('hides restore revision actions for archived publications and slug-conflicting draft revisions', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $bus = app(CommandBus::class);

    $archivedPublicationId = createEventSourcedPublicationFixture($editor, slug: 'history-hidden-archived');
    authenticatePublicationActor($editor);
    $bus->dispatch(new PublishPublication(
        aggregateId: $archivedPublicationId,
        expectedAggregateVersion: 1,
    ));
    $bus->dispatch(new ArchivePublication(
        aggregateId: $archivedPublicationId,
        expectedAggregateVersion: 2,
    ));
    $archivedRevisionId = publicationEventIdFor($archivedPublicationId, PublicationPublished::class);

    $slugConflictPublicationId = createEventSourcedPublicationFixture($editor, slug: 'history-hidden-old-slug');
    $bus->dispatch(new SavePublicationDraft(
        aggregateId: $slugConflictPublicationId,
        payload: publicationDraftPayload('Original draft revision'),
        expectedAggregateVersion: 1,
        slug: 'history-hidden-old-slug',
    ));
    $staleDraftRevisionId = publicationEventIdFor($slugConflictPublicationId, PublicationDraftSaved::class);
    $createdRevisionId = publicationEventIdFor($slugConflictPublicationId, PublicationCreated::class);
    $bus->dispatch(new SavePublicationDraft(
        aggregateId: $slugConflictPublicationId,
        payload: publicationDraftPayload('Renamed draft'),
        expectedAggregateVersion: 2,
        slug: 'history-hidden-new-slug',
    ));
    $bus->dispatch(new CreatePublication(
        aggregateId: (string) Str::uuid7(),
        entityCode: 'blog',
        slug: 'history-hidden-old-slug',
        payload: publicationDraftPayload('Competing slug'),
        expectedAggregateVersion: 0,
    ));

    expect($archivedRevisionId)->not->toBeNull()
        ->and($createdRevisionId)->not->toBeNull()
        ->and($staleDraftRevisionId)->not->toBeNull();

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(RevisionHistory::class, ['record' => $archivedPublicationId])
        ->assertTableActionHidden('restoreRevision', $archivedRevisionId);

    Livewire::test(RevisionHistory::class, ['record' => $slugConflictPublicationId])
        ->assertTableActionHidden('restoreRevision', $createdRevisionId)
        ->assertTableActionHidden('restoreRevision', $staleDraftRevisionId);
});

it('renders a visible correction link to the corrected revision row in publication history', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $corrector = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-correction-link');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Correctable draft title', 'Correctable draft excerpt'),
        expectedAggregateVersion: 1,
        slug: 'history-correction-link',
    ));
    $draftRevisionId = publicationEventIdFor($publicationId, PublicationDraftSaved::class);

    expect($draftRevisionId)->not->toBeNull();

    authenticatePublicationActor($corrector);
    app(CommandBus::class)->dispatch(new CorrectPublicationEvent(
        aggregateId: $publicationId,
        correctedEventId: $draftRevisionId,
        replacementPayload: [
            'payload' => publicationDraftPayload('Corrected draft title', 'Corrected draft excerpt'),
            'slug' => 'history-correction-link',
        ],
        reason: 'Expose a visible history link to the corrected row',
        expectedAggregateVersion: 2,
    ));

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertOk()
        ->assertSee('Corrected')
        ->assertSee('Corrects')
        ->assertSeeHtml('href="#event-'.$draftRevisionId.'"');
});

it('halts the restore revision action with feedback when the publication becomes archived after the page loads', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-restore-archived-after-load');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    $publishedRevisionId = publicationEventIdFor($publicationId, PublicationPublished::class);
    $before = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    expect($publishedRevisionId)->not->toBeNull();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertTableActionVisible('restoreRevision', $publishedRevisionId);

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new ArchivePublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 2,
    ));
    $afterArchive = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    authenticatePublicationActor($editor);

    try {
        $page->call('restoreRevision', $publishedRevisionId);
    } catch (Halt) {
        // Expected when the page converts the rejection into a halted Filament action.
    }

    expect($afterArchive)->toBe($before + 1)
        ->and(DB::table(EventStore::TABLE)->where('aggregate_id', $publicationId)->count())->toBe($afterArchive)
        ->and(Publication::query()->findOrFail($publicationId)->status->value)->toBe('archived');
});

it('rejects restore revision table actions when scope is revoked after the page loads', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-restore-scope-revoked');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    $publishedRevisionId = publicationEventIdFor($publicationId, PublicationPublished::class);
    $before = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    expect($publishedRevisionId)->not->toBeNull();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertTableActionVisible('restoreRevision', $publishedRevisionId);

    bindScopedPublicationAccess([]);
    authenticatePublicationActor($editor);

    try {
        $page->call('restoreRevision', $publishedRevisionId);
    } catch (Halt|ModelNotFoundException) {
        // Stale restore attempts are either halted by the action seam or denied by the record guard.
    }

    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count())->toBe($before);
});

it('rejects restore revision table actions when no concrete actor is available', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-restore-missing-actor');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    $publishedRevisionId = publicationEventIdFor($publicationId, PublicationPublished::class);
    $before = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    expect($publishedRevisionId)->not->toBeNull();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertTableActionVisible('restoreRevision', $publishedRevisionId);

    Auth::guard('web')->logout();
    app('request')->setUserResolver(static fn (): ?User => null);
    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
        }
    });
    app()->forgetInstance(PhotonMutationAccess::class);

    try {
        $page->call('restoreRevision', $publishedRevisionId);
    } catch (Halt) {
        // Expected when actor resolution fails inside the shared action seam.
    }

    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count())->toBe($before);
});

it('rejects restore revision requests from a stale history page after the publication is re-scoped to another entity', function (): void {
    bindScopedPublicationAccess(['publications.blog', 'publications.news']);

    $editor = makePublicationAdminUser();
    $corrector = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-restore-rescoped');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $publicationId,
        expectedAggregateVersion: 1,
    ));
    $publishedRevisionId = publicationEventIdFor($publicationId, PublicationPublished::class);
    $createdEventId = publicationEventIdFor($publicationId, PublicationCreated::class);
    $before = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    expect($publishedRevisionId)->not->toBeNull()
        ->and($createdEventId)->not->toBeNull();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertTableActionVisible('restoreRevision', $publishedRevisionId);

    authenticatePublicationActor($corrector);
    app(CommandBus::class)->dispatch(new CorrectPublicationEvent(
        aggregateId: $publicationId,
        correctedEventId: $createdEventId,
        replacementPayload: [
            'entity_code' => 'news',
            'slug' => 'history-restore-rescoped-news',
            'payload' => publicationDraftPayload('News title', 'News excerpt'),
        ],
        reason: 'Move the publication into the news scope before restore',
        expectedAggregateVersion: 2,
    ));

    bindScopedPublicationAccess(['publications.blog']);
    authenticatePublicationActor($editor);

    expect(fn () => $page->call('$refresh'))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => $page->call('restoreRevision', $publishedRevisionId))
        ->toThrow(ModelNotFoundException::class);

    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count())->toBe($before + 1)
        ->and(Publication::query()->findOrFail($publicationId)->entity_code)->toBe('news');
});

it('denies loading more revision history rows after scope is revoked from a stale page', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-load-more-revoked');

    authenticatePublicationActor($editor);

    for ($version = 1; $version <= 60; $version++) {
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: publicationDraftPayload('History window '.$version),
            expectedAggregateVersion: $version,
            slug: 'history-load-more-'.$version,
        ));
    }

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertSet('visibleRevisionCount', 50);

    bindScopedPublicationAccess([]);
    authenticatePublicationActor($editor);

    expect(fn () => $page->call('$refresh'))
        ->toThrow(ModelNotFoundException::class);

    expect(fn () => $page->instance()->loadOlderRevisions())
        ->toThrow(ModelNotFoundException::class);

    expect($page->instance()->visibleRevisionCount)->toBe(50);
});

it('locks and caps the revision history window on the server', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'history-window-cap');

    authenticatePublicationActor($editor);

    for ($version = 1; $version <= 260; $version++) {
        app(CommandBus::class)->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: publicationDraftPayload('History cap '.$version),
            expectedAggregateVersion: $version,
            slug: 'history-cap-'.$version,
        ));
    }

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(RevisionHistory::class, ['record' => $publicationId])
        ->assertSet('visibleRevisionCount', 50);

    expect(fn () => $page->set('visibleRevisionCount', 10_000))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    $page->call('loadOlderRevisions')
        ->assertSet('visibleRevisionCount', 100)
        ->call('loadOlderRevisions')
        ->assertSet('visibleRevisionCount', 150)
        ->call('loadOlderRevisions')
        ->assertSet('visibleRevisionCount', 200)
        ->call('loadOlderRevisions')
        ->assertSet('visibleRevisionCount', 200);
});

it('publishes a scoped publication through the consumer edit page action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publishPublicationId = createEventSourcedPublicationFixture($editor, slug: 'scoped-publish');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $publishPublicationId])
        ->assertActionVisible('publishDraft');

    expect($page->instance()->expectedAggregateVersionForRecord())->toBe(1);

    $page->instance()->getAction('publishDraft')?->call();

    expect(Publication::query()->findOrFail($publishPublicationId)->status->value)->toBe('published');
});

it('keeps page state and conflict metadata when a stale header action is rejected', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'stale-header-action');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertActionVisible('publishDraft')
        ->set('data.en.title', 'Unsaved local title')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Remote before publish', 'Remote before publish excerpt'),
        expectedAggregateVersion: 1,
        slug: 'remote-before-publish',
    ));

    authenticatePublicationActor($editor);

    expect(fn () => $page->instance()->getAction('publishDraft')?->call())
        ->toThrow(Halt::class);

    $page->assertSet('data.en.title', 'Unsaved local title')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['title'] ?? null)->toBe('Публикация изменилась у другого редактора')
        ->and(Publication::query()->findOrFail($publicationId)->status->value)->toBe('draft');
});

it('discards a scoped publication draft through the consumer edit page action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $discardPublicationId = createEventSourcedPublicationFixture($editor, slug: 'scoped-discard');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $discardPublicationId])
        ->assertActionVisible('discardDraft');

    $page->instance()->getAction('discardDraft')?->call();

    expect(Publication::query()->find($discardPublicationId))->toBeNull();

    $discardedPlaceholder = Publication::query()
        ->withReleasePlaceholders()
        ->findOrFail($discardPublicationId);

    expect($discardedPlaceholder->draft_payload)->toBeNull()
        ->and($discardedPlaceholder->status->value)->toBe('draft');
});

it('archives a scoped publication through the consumer edit page action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $archivePublicationId = createEventSourcedPublicationFixture($editor, slug: 'scoped-archive');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $archivePublicationId,
        expectedAggregateVersion: 1,
    ));

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $archivePublicationId])
        ->assertActionVisible('archivePublication');

    $page->instance()->getAction('archivePublication')?->call();

    expect(Publication::query()->findOrFail($archivePublicationId)->status->value)->toBe('archived');
});

it('restores a scoped publication through the consumer edit page action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $restorePublicationId = createEventSourcedPublicationFixture($editor, slug: 'scoped-restore');

    authenticatePublicationActor($editor);
    app(CommandBus::class)->dispatch(new PublishPublication(
        aggregateId: $restorePublicationId,
        expectedAggregateVersion: 1,
    ));
    app(CommandBus::class)->dispatch(new ArchivePublication(
        aggregateId: $restorePublicationId,
        expectedAggregateVersion: 2,
    ));

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $restorePublicationId])
        ->assertActionVisible('restorePublication');

    $page->instance()->getAction('restorePublication')?->call();

    expect(Publication::query()->findOrFail($restorePublicationId)->status->value)->toBe('published');
});

it('corrects a scoped publication through the consumer edit page action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $correctPublicationId = createEventSourcedPublicationFixture($editor, slug: 'scoped-correct');

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $correctPublicationId])
        ->assertActionVisible('correctPublication');

    $page->instance()->getAction('correctPublication')?->call([
        'data' => [
            'corrected_event_id' => publicationEventIdFor($correctPublicationId, PublicationCreated::class),
            'en' => [
                'title' => 'Scoped correction',
                'excerpt' => 'Scoped correction excerpt',
                'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            ],
            'published_at' => '2026-05-14T10:00:00+00:00',
            'reason' => 'Scoped publication correction',
        ],
    ]);

    $publication = Publication::query()->findOrFail($correctPublicationId);

    expect($publication->title)->toBe('Scoped correction')
        ->and(PublicationPayload::content($publication->draft_payload, 'en'))->toBe(['type' => 'doc', 'content' => [['type' => 'paragraph']]])
        ->and(PublicationPayload::normalize($publication->draft_payload)['published_at'])->toBe('2026-05-14T10:00:00+00:00');
});

it('keeps correct modal fields when the correction action conflicts', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $remoteEditor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'correct-conflict');
    $createdEventId = publicationEventIdFor($publicationId, PublicationCreated::class);

    expect($createdEventId)->not->toBeNull();

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->mountAction('correctPublication')
        ->set('mountedActions.0.data.corrected_event_id', $createdEventId)
        ->set('mountedActions.0.data.en.title', 'Local corrected title')
        ->set('mountedActions.0.data.reason', 'Keep this reason')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    authenticatePublicationActor($remoteEditor);
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: publicationDraftPayload('Remote correction conflict', 'Remote correction conflict excerpt'),
        expectedAggregateVersion: 1,
    ));

    authenticatePublicationActor($editor);

    $page->callMountedAction()
        ->assertSet('mountedActions.0.name', 'correctPublication')
        ->assertSet('mountedActions.0.data.corrected_event_id', $createdEventId)
        ->assertSet('mountedActions.0.data.en.title', 'Local corrected title')
        ->assertSet('mountedActions.0.data.reason', 'Keep this reason')
        ->assertSet('photonEventSourcedFormState.expected_aggregate_versions.default.expected_aggregate_version', 1);

    $notifications = new FilamentNotifications;
    $notifications->mount();
    $notification = $notifications->notifications->last()?->toArray();

    expect($notification)->toBeArray()
        ->and($notification['title'] ?? null)->toBe('Публикация изменилась у другого редактора')
        ->and((string) ($notification['body'] ?? ''))->toContain('en.title');
});

it('validates malformed correction timestamps before dispatching the action', function (): void {
    bindScopedPublicationAccess(['publications.blog']);

    $editor = makePublicationAdminUser();
    $publicationId = createEventSourcedPublicationFixture($editor, slug: 'invalid-correction-date');
    $before = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count();

    authenticatePublicationActor($editor);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(EditPublication::class, ['record' => $publicationId])
        ->assertActionVisible('correctPublication');

    expect(fn () => $page->instance()->getAction('correctPublication')?->call([
        'data' => [
            'corrected_event_id' => publicationEventIdFor($publicationId, PublicationCreated::class),
            'published_at' => 'not-a-real-date',
            'reason' => 'Probe invalid correction input',
        ],
    ]))->toThrow(ValidationException::class);

    expect(DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->count())->toBe($before);
});

function makePublicationAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function createEventSourcedPublicationFixture(User $user, string $entityCode = 'blog', ?string $slug = null): string
{
    $publicationId = (string) Str::uuid7();
    authenticatePublicationActor($user);

    app(CommandBus::class)->dispatch(new CreatePublication(
        aggregateId: $publicationId,
        entityCode: $entityCode,
        slug: $slug ?? 'conflict-fixture',
        payload: publicationDraftPayload('Initial title'),
        expectedAggregateVersion: 0,
    ));

    return $publicationId;
}

/**
 * @return array<string, mixed>
 */
function publicationDraftPayload(string $title, ?string $excerpt = null): array
{
    return PublicationPayload::normalize([
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $excerpt,
                'content' => [
                    'type' => 'doc',
                    'content' => [],
                ],
            ],
        ],
    ]);
}

function authenticatePublicationActor(User $user): void
{
    Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    Sanctum::actingAs($user);
    app('request')->setUserResolver(static fn (): User => $user);
}

function publicationEventIdFor(string $publicationId, string $eventType): ?string
{
    return DB::table(EventStore::TABLE)
        ->where('aggregate_id', $publicationId)
        ->where('event_type', $eventType)
        ->orderBy('aggregate_version')
        ->value('event_id');
}

/**
 * @param  array<string, mixed>  $payload
 */
function seedPublishedDraftState(string $publicationId, string $slug, array $payload): void
{
    app(CommandBus::class)->dispatch(new SavePublicationDraft(
        aggregateId: $publicationId,
        payload: $payload,
        expectedAggregateVersion: 2,
        slug: $slug,
    ));
}

function bindScopedPublicationAccess(array $allowedDocumentKeys): void
{
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowedDocumentKeys) implements PhotonAuthorizer
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return Auth::user() !== null && in_array($documentKey, $this->allowedDocumentKeys, true);
        }
    });

    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class($allowedDocumentKeys) implements PhotonMutationAccess
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            $actor = CurrentActorResolver::standardize(Auth::user());

            if ($actor === null) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            return $actor;
        }
    });

    app()->forgetInstance(PhotonAuthorizer::class);
    app()->forgetInstance(PhotonMutationAccess::class);
}
