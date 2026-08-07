<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A1/P4-profile Slice 1 — a SCOPED (branch) draft save routes to the per-branch
 * projection WITHOUT touching the live default-workspace draft surface, and a
 * scoped save may omit the document (the page's CURRENT payload is recorded as
 * the branch draft). This is the producer the studio Document Bar drives once
 * profile pages become writable. PUBLISH is intentionally out of scope (it is not
 * scope-correct yet).
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'branch-7', 'label' => 'Bo'], JSON_THROW_ON_ERROR);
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
function branchPagePayload(string $slug, string $name): array
{
    return ['id' => 'photon-'.$slug, 'name' => $name, 'route' => '/'.$slug, 'blocks' => []];
}

function branchLiveVersion(string $documentId): int
{
    $version = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

it('records a scoped branch draft from a default-payload save off the live surface, and discards it', function (): void {
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-save-'.uniqid();
    $documentId = (string) Str::uuid7();
    $profileId = (string) Str::uuid7();
    $scopeId = 'branch:'.$profileId.':main';

    // Published page (default workspace) — current payload "Original".
    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Scoped save WITHOUT a document → defaults to the current payload and routes
    // to the per-branch projection. (Studio "Save draft" on a profile page.)
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: [],
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    $branchDraft = $store->find($documentId, $scopeId);
    $liveView = DocumentView::query()->findOrFail($documentId);

    expect($store->exists($documentId, $scopeId))->toBeTrue()
        ->and($branchDraft?->draft_payload['name'] ?? null)->toBe('Original') // defaulted to current
        ->and($liveView->draft_payload)->toBeNull()                          // live surface untouched
        ->and($liveView->current_payload['name'] ?? null)->toBe('Original')
        // The scoped event rode the live stream and bumped the aggregate version;
        // DocumentView.aggregate_version (the studio baseline's expected version)
        // must track it, else the NEXT scoped command 409s against a stale version.
        ->and((int) $liveView->aggregate_version)->toBe(branchLiveVersion($documentId));

    // Scoped discard → the branch-draft row is gone, the live surface stays clean,
    // and the baseline version stays in sync with the (now-advanced) live stream.
    $bus->dispatch(new DiscardDocumentDraft(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    $afterDiscard = DocumentView::query()->findOrFail($documentId);

    expect($store->exists($documentId, $scopeId))->toBeFalse()
        ->and($afterDiscard->draft_payload)->toBeNull()
        ->and((int) $afterDiscard->aggregate_version)->toBe(branchLiveVersion($documentId));
});

it('refuses a branch publish when the branch has no draft to publish', function (): void {
    $bus = app(CommandBus::class);
    $slug = 'branch-pub-empty-'.uniqid();
    $documentId = (string) Str::uuid7();

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Publishing a branch with no staged draft is a clean 409 — there is nothing
    // to promote (the studio hides Publish unless a branch draft exists).
    expect(fn () => $bus->dispatch(new PublishDocument(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: 'branch:'.(string) Str::uuid7().':main',
    )))->toThrow(HttpException::class);
});

it('publishes a branch draft to the branch surface, clearing the draft and leaving the live page untouched', function (): void {
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-pub2-'.uniqid();
    $documentId = (string) Str::uuid7();
    $profileId = (string) Str::uuid7();
    $scopeId = 'branch:'.$profileId.':main';

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Branch draft = an explicit edited payload on this branch.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: branchPagePayload($slug, 'Branch edit'),
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    // Scoped publish promotes the branch draft to the branch published surface.
    $bus->dispatch(new PublishDocument(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    $row = $store->find($documentId, $scopeId);
    $liveView = DocumentView::query()->findOrFail($documentId);

    expect($row?->published_payload['name'] ?? null)->toBe('Branch edit')      // promoted
        ->and($row?->draft_payload)->toBeNull()                                // draft cleared
        ->and((string) $row?->status)->toBe('published')
        ->and((int) $row?->published_aggregate_version)->toBe(branchLiveVersion($documentId))
        ->and($store->hasDraft($documentId, $scopeId))->toBeFalse()            // no working draft remains
        // The live DEFAULT surface is NEVER touched by a branch publish.
        ->and($liveView->current_payload['name'] ?? null)->toBe('Original')
        ->and($liveView->draft_payload)->toBeNull();
});

it('keeps the branch published surface when a later branch draft is discarded', function (): void {
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-pub3-'.uniqid();
    $documentId = (string) Str::uuid7();
    $profileId = (string) Str::uuid7();
    $scopeId = 'branch:'.$profileId.':main';

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Draft v1 -> publish (branch published surface = 'Published v1').
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: branchPagePayload($slug, 'Published v1'),
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));
    $bus->dispatch(new PublishDocument(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    // A NEW working draft v2 on top of the published surface, then discard it.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: branchPagePayload($slug, 'Working v2'),
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));
    expect($store->hasDraft($documentId, $scopeId))->toBeTrue();

    $bus->dispatch(new DiscardDocumentDraft(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    $row = $store->find($documentId, $scopeId);

    // The discard drops the working draft but the published surface survives — the
    // row is NOT deleted (it holds the branch's published page).
    expect($store->exists($documentId, $scopeId))->toBeTrue()
        ->and($row?->draft_payload)->toBeNull()
        ->and($row?->published_payload['name'] ?? null)->toBe('Published v1')
        ->and($store->hasDraft($documentId, $scopeId))->toBeFalse();
});

it('does not leak a branch draft into the shared aggregate — a later default publish keeps the live payload', function (): void {
    $bus = app(CommandBus::class);
    $aggregates = app(DocumentAggregateHydrator::class);
    $slug = 'branch-leak-'.uniqid();
    $documentId = (string) Str::uuid7();
    $profileId = (string) Str::uuid7();
    $scopeId = 'branch:'.$profileId.':main';

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Branch draft + branch publish (Slice 2).
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: branchPagePayload($slug, 'Branch only'),
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));
    $bus->dispatch(new PublishDocument(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: $scopeId,
    ));

    // The shared aggregate must NOT hold the branch draft — a scoped lifecycle is
    // projection-only, never the canonical surface. (Without the fix this is
    // 'Branch only', baked into the snapshot, and the default publish below would
    // promote it onto the live page.)
    expect($aggregates->load($documentId)->draftPayload())->toBeNull();

    // A DEFAULT-workspace (null-scope) publish therefore re-publishes the current
    // payload, never the branch payload — the live page stays 'Original'.
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    $liveView = DocumentView::query()->findOrFail($documentId);
    expect($liveView->current_payload['name'] ?? null)->toBe('Original')
        ->and($liveView->draft_payload)->toBeNull();
});

it('refuses a branch discard when the branch has no draft', function (): void {
    $bus = app(CommandBus::class);
    $slug = 'branch-disc-empty-'.uniqid();
    $documentId = (string) Str::uuid7();

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    // Discarding a branch with no staged draft is a clean 409 (nothing to discard).
    expect(fn () => $bus->dispatch(new DiscardDocumentDraft(
        documentId: $documentId,
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: 'branch:'.(string) Str::uuid7().':main',
    )))->toThrow(HttpException::class);
});

it('keeps two branches isolated — a scoped draft on one branch does not appear on another', function (): void {
    $bus = app(CommandBus::class);
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-iso-'.uniqid();
    $documentId = (string) Str::uuid7();

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: branchPagePayload($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchLiveVersion($documentId)));

    $profileId = (string) Str::uuid7();

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: branchPagePayload($slug, 'Feature edit'),
        expectedAggregateVersion: branchLiveVersion($documentId),
        scopeId: 'branch:'.$profileId.':feature',
    ));

    expect($store->exists($documentId, 'branch:'.$profileId.':feature'))->toBeTrue()
        ->and($store->find($documentId, 'branch:'.$profileId.':feature')?->draft_payload['name'] ?? null)->toBe('Feature edit')
        ->and($store->exists($documentId, 'branch:'.$profileId.':main'))->toBeFalse(); // other branch unaffected
});
