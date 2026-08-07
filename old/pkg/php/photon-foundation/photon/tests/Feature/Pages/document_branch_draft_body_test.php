<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;

/**
 * A1/P4-profile Slice 3 — a profile-branch page may carry its own draft BODY: a
 * PER-BRANCH DocumentBody aggregate addressed by a descriptor on the branch row,
 * NEVER by rebinding the shadow Document's shared body_ref (which would leak the
 * branch edit onto the live serve and every other branch). A branch publish
 * promotes the draft body descriptor to the published one; a discard reclaims the
 * abandoned per-branch body. Flag-gated `es_draft_body`; dormant (nothing serves
 * a branch body yet) until the per-branch serve switch.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'branch-9', 'label' => 'Bo'], JSON_THROW_ON_ERROR);
        }
    });
    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return true;
        }
    });
    Config::set('photon.manage_middleware', []);
    Config::set('photon.es_draft_body', true);
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('photon.versioned_state.files.driver', 'local');
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Config::set('photon.versioned_state.partitions.archive_storage.disk', 'blob-archive');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', 'archive');
    Storage::fake('blob-permanent');
    Storage::fake('blob-archive');
});

/** @return array<int, array<string, mixed>> */
function branchBodyBlocks(string $title): array
{
    return [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];
}

function branchBodySnapshot(array $blocks): DocumentBodySnapshotInput
{
    return DocumentBodySnapshotInput::fromServerSnapshot('en', app(YDocSnapshotter::class)->encodeBlocks($blocks));
}

function branchBodyLiveVersion(string $documentId): int
{
    $v = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->value('aggregate_version');

    return is_numeric($v) ? max(0, (int) $v) : 0;
}

/** @return array{0:string,1:string,2:string} [documentId, publishedBodyId, scopeId] */
function setupBranchBodyPage(): array
{
    $bus = app(CommandBus::class);
    $slug = 'branch-body-'.uniqid();
    $documentId = (string) Str::uuid7();
    $publishedBodyId = (string) Str::uuid7();
    $scopeId = 'branch:'.(string) Str::uuid7().':main';

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'Original', 'route' => '/'.$slug, 'blocks' => []],
        bodyAggregateId: $publishedBodyId,
        bodyReferenceId: (string) Str::uuid7(),
        initialBodySnapshot: branchBodySnapshot(branchBodyBlocks('Published body')),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchBodyLiveVersion($documentId)));

    return [$documentId, $publishedBodyId, $scopeId];
}

it('provisions a per-branch draft body off the shared ref, leaving the live serve untouched', function (): void {
    [$documentId, $publishedBodyId, $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);

    $beforeRef = DocumentView::query()->findOrFail($documentId);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'x', 'name' => 'Branch WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId),
        scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Branch body edit')),
    ));

    $row = $store->find($documentId, $scopeId);
    $branchBodyId = $row?->draft_body_descriptor['body_aggregate_id'] ?? null;
    $afterRef = DocumentView::query()->findOrFail($documentId);

    expect($branchBodyId)->toBeString()->not->toBe($publishedBodyId)            // distinct per-branch body
        ->and(DocumentBodyView::query()->find($branchBodyId)?->locale_snapshots['en'] ?? null)->not->toBeNull()
        // The shadow's shared body_ref / served body is NEVER touched by a branch body.
        ->and($afterRef->body_ref_id)->toBe($beforeRef->body_ref_id)
        ->and($afterRef->body_aggregate_id)->toBe($publishedBodyId)
        ->and(app(EventSourcedStaticPageRepository::class)->assemble($afterRef, 'en')->toArray()['blocks'][0]['props']['title'] ?? null)
        ->toBe('Published body');
});

it('reuses the same per-branch body aggregate across successive scoped saves', function (): void {
    [$documentId, , $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'v1', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Body v1')),
    ));
    $firstBodyId = $store->find($documentId, $scopeId)?->draft_body_descriptor['body_aggregate_id'] ?? null;

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'v2', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Body v2')),
    ));
    $secondBodyId = $store->find($documentId, $scopeId)?->draft_body_descriptor['body_aggregate_id'] ?? null;

    expect($firstBodyId)->toBeString()->and($secondBodyId)->toBe($firstBodyId); // reused, no orphan
});

it('promotes the branch draft body descriptor to published on a branch publish', function (): void {
    [$documentId, , $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Branch body')),
    ));
    $branchBodyId = $store->find($documentId, $scopeId)?->draft_body_descriptor['body_aggregate_id'] ?? null;

    $bus->dispatch(new PublishDocument($documentId, branchBodyLiveVersion($documentId), scopeId: $scopeId));

    $row = $store->find($documentId, $scopeId);

    expect($row?->published_body_descriptor['body_aggregate_id'] ?? null)->toBe($branchBodyId) // promoted
        ->and($row?->draft_body_descriptor)->toBeNull();                                       // draft cleared
});

it('reclaims the abandoned per-branch body blob on discard (archives + removes the live blob)', function (): void {
    [$documentId, , $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Throwaway branch body')),
    ));
    $branchBodyId = $store->find($documentId, $scopeId)?->draft_body_descriptor['body_aggregate_id'] ?? null;
    $liveBefore = Storage::disk('blob-permanent')->allFiles();
    $archBefore = count(Storage::disk('blob-archive')->allFiles());

    $bus->dispatch(new DiscardDocumentDraft(
        documentId: $documentId,
        expectedAggregateVersion: branchBodyLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    expect($store->exists($documentId, $scopeId))->toBeFalse()                       // never-published branch row dropped
        ->and(count(Storage::disk('blob-archive')->allFiles()))->toBe($archBefore + 1) // body archived
        ->and(count(Storage::disk('blob-permanent')->allFiles()))->toBeLessThan(count($liveBefore)); // live blob removed
    expect($branchBodyId)->toBeString();
});

it('never reclaims the default-workspace draft body when a branch save coexists on the shared shadow', function (): void {
    [$documentId, , $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);

    // A DEFAULT-workspace (null-scope) draft body D on the same shadow document.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'x', 'name' => 'Default WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId),
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Default draft body')),
    ));
    // D lives on the AGGREGATE (the shadow's DocumentView.current_body_descriptor is
    // null — projectBodyReference sets body_ref_id, not the descriptor column — so
    // the projector cannot persist it; the aggregate is its source of truth, which
    // is exactly why the buggy reclaim read it from the aggregate).
    $defaultDraftBody = app(DocumentAggregateHydrator::class)
        ->load($documentId)->distinctDraftBodyAggregateId();
    $liveBlobs = count(Storage::disk('blob-permanent')->allFiles());
    $archBefore = count(Storage::disk('blob-archive')->allFiles());

    // A metadata-only BRANCH save on the SAME documentId must NOT reclaim D's blob
    // (the shadow documentId is shared across scopes; the aggregate holds the
    // DEFAULT draft body, which a branch save must never abandon).
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'x', 'name' => 'Branch WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    expect($defaultDraftBody)->toBeString()
        ->and(count(Storage::disk('blob-permanent')->allFiles()))->toBe($liveBlobs) // D's blob not deleted
        ->and(count(Storage::disk('blob-archive')->allFiles()))->toBe($archBefore)  // nothing archived
        ->and(DocumentBodyView::query()->find($defaultDraftBody)?->locale_snapshots['en'] ?? null)->not->toBeNull();
});

it('does not reclaim a PUBLISHED branch body when a later draft is discarded', function (): void {
    [$documentId, , $scopeId] = setupBranchBodyPage();
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);

    // Body draft -> publish (the branch body becomes the published body).
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'WIP', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
        bodySnapshot: branchBodySnapshot(branchBodyBlocks('Published branch body')),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchBodyLiveVersion($documentId), scopeId: $scopeId));
    $publishedBranchBody = $store->find($documentId, $scopeId)?->published_body_descriptor['body_aggregate_id'] ?? null;

    // A NEW metadata-only draft (no body) on top, then discard it. The published
    // branch body must survive (it is referenced by published_body_descriptor).
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId, documentPayload: ['id' => 'x', 'name' => 'WIP2', 'route' => '/x', 'blocks' => []],
        expectedAggregateVersion: branchBodyLiveVersion($documentId), scopeId: $scopeId,
    ));
    $archBefore = count(Storage::disk('blob-archive')->allFiles());

    $bus->dispatch(new DiscardDocumentDraft(
        documentId: $documentId,
        expectedAggregateVersion: branchBodyLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    $row = $store->find($documentId, $scopeId);

    expect($row?->published_body_descriptor['body_aggregate_id'] ?? null)->toBe($publishedBranchBody) // survives
        ->and(DocumentBodyView::query()->find($publishedBranchBody)?->locale_snapshots['en'] ?? null)->not->toBeNull()
        ->and(count(Storage::disk('blob-archive')->allFiles()))->toBe($archBefore);  // nothing reclaimed
});
