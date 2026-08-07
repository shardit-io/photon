<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Events\DocumentLivePromoted;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleasePublisher;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;

/**
 * A1/P4 — release drivers for the page Document aggregate. Staging a page edit
 * into a release materializes a preview (release_payload + release_contents)
 * without mutating the live payload (DocumentReleasePreviewDriver); publishing
 * the release promotes it to live and marks an overlapping local draft stale
 * (DocumentReleasePublishDriver + StaleDraftDetector::markReleaseImpact). This is
 * the GAPS A6 reachability path: a release publish is what makes the
 * DocumentMergeSurfaceProvider merge surface prod-reachable.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'release-7', 'label' => 'Riley'], JSON_THROW_ON_ERROR);
        }
    });
    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return true;
        }
    });
    config()->set('photon.manage_middleware', []);
});

/** @return array<string, mixed> */
function releasePagePayload(string $slug, string $name): array
{
    return ['id' => 'photon-'.$slug, 'name' => $name, 'route' => '/'.$slug, 'blocks' => []];
}

function releasePageLiveVersion(string $documentId): int
{
    $version = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

/** Create + publish a page so a live published row exists with a DocumentPublished head. */
function seedPublishedReleasePage(string $documentId, string $slug, string $name): void
{
    $bus = app(CommandBus::class);

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: releasePagePayload($slug, $name),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, releasePageLiveVersion($documentId)));
}

it('stages a page edit into a release preview without mutating the live payload', function (): void {
    $store = app(EventStore::class);
    $slug = 'rel-preview-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedPublishedReleasePage($documentId, $slug, 'Live published');
    $store->append(Release::create('Preview release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    // Two release-scoped edits — only the latest defines the preview.
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Release draft A')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Release draft B')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 1,
        context: new AppendContext(releaseId: $releaseId),
    );

    $view = DocumentView::query()->findOrFail($documentId);
    $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, Document::TYPE, $documentId), false);

    expect($view->current_payload['name'] ?? null)->toBe('Live published')
        ->and($view->draft_payload)->toBeNull()
        ->and($view->release_payload['release_id'] ?? null)->toBe($releaseId)
        ->and($view->release_payload['payload']['name'] ?? null)->toBe('Release draft B')
        ->and($view->release_aggregate_version)->not->toBeNull()
        ->and($releaseEvents)->toHaveCount(2)
        ->and(DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->value('version'))->toBe(2)
        ->and(DB::table('release_contents')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->count())->toBe(1);
});

it('promotes a staged page to live on release publish and marks an overlapping local draft stale', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'rel-publish-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    // Published page (base name "Original").
    seedPublishedReleasePage($documentId, $slug, 'Original');

    // A LOCAL draft changes name -> "Local", pinned against the published head.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: releasePagePayload($slug, 'Local'),
        expectedAggregateVersion: releasePageLiveVersion($documentId),
    ));

    // A release stages a DIFFERENT edit to the same field: name -> "Remote".
    $store->append(Release::create('Publishable release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Remote')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    // The local draft is intact and the live payload is still "Original" pre-publish.
    $before = DocumentView::query()->findOrFail($documentId);
    expect($before->current_payload['name'] ?? null)->toBe('Original')
        ->and($before->draft_payload['name'] ?? null)->toBe('Local');

    $manifest = app(ReleasePublisher::class)->publish($releaseId, 1);

    $liveEvents = collect($store->loadStream(Document::TYPE, $documentId))
        ->map(fn (object $event): string => $event::class)
        ->all();
    $after = DocumentView::query()->findOrFail($documentId);
    $resolution = app(StaleDraftDetector::class)->resolve(Document::TYPE, $documentId);

    expect($manifest->entries())->toHaveCount(1)
        ->and($manifest->entries()[0]->aggregateId)->toBe($documentId)
        // Release payload promoted to live.
        ->and($after->current_payload['name'] ?? null)->toBe('Remote')
        ->and($liveEvents)->toContain(DocumentLivePromoted::class)
        // Local draft PRESERVED (not clobbered) and marked stale.
        ->and($after->draft_payload['name'] ?? null)->toBe('Local')
        ->and($after->draft_stale_since)->not->toBeNull()
        ->and($liveEvents)->toContain(DraftMarkedStale::class)
        // The merge surface is now reachable: both sides changed `name`.
        ->and($resolution->requiresManualMerge())->toBeTrue()
        ->and($resolution->surface?->draftChangedPaths)->toContain('name')
        ->and($resolution->surface?->releasedChangedPaths)->toContain('name')
        // Preview cache cleared after publish.
        ->and($after->release_payload)->toBeNull()
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->count())->toBe(0);
});

it('clears the page release preview when the release is cancelled', function (): void {
    $store = app(EventStore::class);
    $slug = 'rel-cancel-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedPublishedReleasePage($documentId, $slug, 'Live');
    $store->append(Release::create('Cancel release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Release draft')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    expect(DocumentView::query()->findOrFail($documentId)->release_payload['release_id'] ?? null)->toBe($releaseId);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $store->append($release->cancel('stop'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $view = DocumentView::query()->findOrFail($documentId);

    expect($view->release_payload)->toBeNull()
        ->and($view->release_aggregate_version)->toBeNull()
        ->and($view->current_payload['name'] ?? null)->toBe('Live')
        ->and(DB::table('release_aggregate_versions')->where('release_id', $releaseId)->count())->toBe(0)
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->count())->toBe(0);
});

it('rebuilds the page preview from a surviving release when the owning release terminates', function (): void {
    $store = app(EventStore::class);
    $slug = 'rel-survive-'.uniqid();
    $documentId = (string) Str::uuid7();
    $firstReleaseId = (string) Str::uuid7();
    $secondReleaseId = (string) Str::uuid7();

    seedPublishedReleasePage($documentId, $slug, 'Live');
    $store->append(Release::create('First release'), Release::TYPE, $firstReleaseId, expectedAggregateVersion: 0);
    $store->append(Release::create('Second release'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 0);

    // The same page is staged into TWO releases — each release has its own scope
    // counter, so both stage at release-version 0. The second (latest) write owns
    // the cached preview.
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'First release draft')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $firstReleaseId),
    );
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Second release draft')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $secondReleaseId),
    );

    expect(DocumentView::query()->findOrFail($documentId)->release_payload['payload']['name'] ?? null)
        ->toBe('Second release draft');

    // Cancelling the owning (second) release rebuilds the preview from the
    // surviving first release — the cleanup() surviving-release branch.
    $secondRelease = Release::reconstitute($store->loadStream(Release::TYPE, $secondReleaseId));
    $store->append($secondRelease->cancel('stop'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 1);

    $view = DocumentView::query()->findOrFail($documentId);

    expect($view->release_payload['release_id'] ?? null)->toBe($firstReleaseId)
        ->and($view->release_payload['payload']['name'] ?? null)->toBe('First release draft')
        ->and(DB::table('release_contents')->where('release_id', $firstReleaseId)->count())->toBe(1)
        ->and(DB::table('release_contents')->where('release_id', $secondReleaseId)->count())->toBe(0);
});

it('fails with a clean domain error when a staged route rename collides with another live page', function (): void {
    $store = app(EventStore::class);
    $slugA = 'rel-collide-a-'.uniqid();
    $slugB = 'rel-collide-b-'.uniqid();
    $docA = (string) Str::uuid7();
    $docB = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedPublishedReleasePage($docA, $slugA, 'Page A');
    seedPublishedReleasePage($docB, $slugB, 'Page B');

    // A release stages page A with a route renamed onto page B's live route.
    $store->append(Release::create('Colliding release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new DocumentDraftSaved($docA, ['id' => 'photon-'.$slugA, 'name' => 'Page A', 'route' => '/'.$slugB, 'blocks' => []]),
        Document::TYPE,
        $docA,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    // Publishing must surface a readable route-conflict error (pre-flight), NOT an
    // opaque UNIQUE(route) violation deep in the projector dispatch.
    expect(fn () => app(ReleasePublisher::class)->publish($releaseId, 1))
        ->toThrow(LogicException::class, 'is already used by another page');

    // Both pages keep their original live routes — the failed publish rolled back.
    expect(DocumentView::query()->findOrFail($docA)->current_payload['route'] ?? null)->toBe('/'.$slugA)
        ->and(DocumentView::query()->findOrFail($docB)->current_payload['route'] ?? null)->toBe('/'.$slugB);
});

it('exposes the materialized release payload via the preview endpoint (release lens)', function (): void {
    $store = app(EventStore::class);
    $slug = 'rel-preview-payload-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedPublishedReleasePage($documentId, $slug, 'Live published');
    $store->append(Release::create('Preview payload release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new DocumentDraftSaved($documentId, releasePagePayload($slug, 'Staged for preview')),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    // The release lens now returns the FULL materialized staged payload (not just
    // the wrapper) so a client can diff the release against the live state.
    test()->getJson(
        '/api/photon/v1/versioned-state/preview?aggregateType=document&aggregateId='.$documentId.'&lens=release&releaseId='.$releaseId,
    )
        ->assertOk()
        ->assertJsonPath('aggregateId', $documentId)
        ->assertJsonPath('releasePayload.name', 'Staged for preview')
        ->assertJsonPath('releasePayload.route', '/'.$slug)
        // The existing wrapper shape is preserved (additive change).
        ->assertJsonPath('state.content.releaseId', $releaseId);
});

it('refuses to stage a release-created page that has no live projection row', function (): void {
    $store = app(EventStore::class);
    $slug = 'rel-created-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Release-created page'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    // A page that first appears INSIDE a release (no live row) is deferred — the
    // preview driver guards it loud rather than synthesizing a placeholder row.
    expect(fn () => $store->append(
        new DocumentCreated(
            documentId: $documentId,
            pageKey: 'page:'.$slug,
            documentPayload: releasePagePayload($slug, 'Created in release'),
        ),
        Document::TYPE,
        $documentId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    ))->toThrow(LogicException::class);
});
