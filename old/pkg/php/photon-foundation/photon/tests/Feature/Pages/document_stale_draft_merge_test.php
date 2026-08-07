<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\ResolveDocumentDraftConflict;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Commands\UpdateDocumentMetadata;
use Init\Photon\Pages\Releases\DocumentMergeSurfaceProvider;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\DraftMergeSurface;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;

/**
 * A1/P4 — the DocumentMergeSurfaceProvider makes a stale page draft resolvable
 * field-by-field, so StaleDraftDetector reports requiresManualMerge() and
 * ResolveDocumentDraftConflict merges instead of always returning the inert
 * "no_conflict_to_resolve" 409. This unblocks GAPS A6 (the stale-draft/conflict
 * UI now has a real backend). The page payload IS the merge surface.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'editor-7', 'label' => 'Casey'], JSON_THROW_ON_ERROR);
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
});

/** @return array<string, mixed> */
function mergePageDoc(string $slug, string $name): array
{
    return ['id' => 'photon-'.$slug, 'name' => $name, 'route' => '/'.$slug, 'blocks' => []];
}

function documentAggregateVersion(string $documentId): int
{
    $version = app('db')->table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

/** @param  list<string>  $releasedChangedPaths */
function markDocumentDraftStale(string $documentId, array $releasedChangedPaths): void
{
    app(EventStore::class)->append(
        new DraftMarkedStale(
            aggregateId: $documentId,
            releaseId: 'release-'.$documentId,
            staleSince: now('UTC')->toIso8601String(),
            releasedChangedPaths: $releasedChangedPaths,
        ),
        Document::TYPE,
        $documentId,
        documentAggregateVersion($documentId),
    );
}

it('merges a conflicting page field by selection (resolveManual)', function (): void {
    $provider = app(DocumentMergeSurfaceProvider::class);

    // base name "Original"; both the published surface and the draft changed it.
    $surface = new DraftMergeSurface(
        aggregateType: Document::TYPE,
        aggregateId: 'doc-1',
        releaseId: null,
        draftBaseEventId: 'e1',
        currentEventId: 'e2',
        base: mergePageDoc('p', 'Original'),
        current: mergePageDoc('p', 'Remote'),
        draft: mergePageDoc('p', 'Local'),
        draftChangedPaths: ['name'],
        releasedChangedPaths: ['name'],
    );

    $keepDraft = $provider->resolveManual($surface, ['name' => 'draft']);
    $keepCurrent = $provider->resolveManual($surface, ['name' => 'current']);

    expect($keepDraft->draftPayload['name'])->toBe('Local')
        ->and($keepCurrent->draftPayload['name'])->toBe('Remote')
        ->and($keepDraft->rebasedToEventId)->toBe('e2')
        ->and($keepDraft->fieldSelections)->toBe(['name' => 'draft']);
});

it('auto-applies a draft-only change and starts from current for disjoint paths (autoRebase)', function (): void {
    $provider = app(DocumentMergeSurfaceProvider::class);

    // draft changed name; current changed route — disjoint, no manual choice needed.
    $surface = new DraftMergeSurface(
        aggregateType: Document::TYPE,
        aggregateId: 'doc-1',
        releaseId: null,
        draftBaseEventId: 'e1',
        currentEventId: 'e2',
        base: ['id' => 'x', 'name' => 'Original', 'route' => '/a', 'blocks' => []],
        current: ['id' => 'x', 'name' => 'Original', 'route' => '/b', 'blocks' => []],
        draft: ['id' => 'x', 'name' => 'Local', 'route' => '/a', 'blocks' => []],
        draftChangedPaths: ['name'],
        releasedChangedPaths: ['route'],
    );

    $merged = $provider->autoRebase($surface);

    // Draft's name wins; current's route is kept.
    expect($merged->draftPayload['name'])->toBe('Local')
        ->and($merged->draftPayload['route'])->toBe('/b');
});

it('refuses resolveManual when a conflicting path has no selection', function (): void {
    $provider = app(DocumentMergeSurfaceProvider::class);

    $surface = new DraftMergeSurface(
        aggregateType: Document::TYPE,
        aggregateId: 'doc-1',
        releaseId: null,
        draftBaseEventId: 'e1',
        currentEventId: 'e2',
        base: mergePageDoc('p', 'Original'),
        current: mergePageDoc('p', 'Remote'),
        draft: mergePageDoc('p', 'Local'),
        draftChangedPaths: ['name'],
        releasedChangedPaths: ['name'],
    );

    expect(fn () => $provider->resolveManual($surface, []))->toThrow(LogicException::class);
});

it('merges a nested dotted-path conflict by selection (getByPath/setByPath segment walk)', function (): void {
    $provider = app(DocumentMergeSurfaceProvider::class);

    $base = ['id' => 'x', 'name' => 'Page', 'route' => '/x', 'blocks' => [], 'seo' => ['title' => 'Base SEO']];
    $surface = new DraftMergeSurface(
        aggregateType: Document::TYPE,
        aggregateId: 'doc-1',
        releaseId: null,
        draftBaseEventId: 'e1',
        currentEventId: 'e2',
        base: $base,
        current: [...$base, 'seo' => ['title' => 'Remote SEO']],
        draft: [...$base, 'seo' => ['title' => 'Local SEO']],
        draftChangedPaths: ['seo.title'],
        releasedChangedPaths: ['seo.title'],
    );

    $merged = $provider->resolveManual($surface, ['seo.title' => 'draft']);

    expect($merged->draftPayload['seo']['title'] ?? null)->toBe('Local SEO');
});

it('fails loud (no silent data loss) when a disjoint stale page draft would auto-rebase', function (): void {
    $slug = 'p4rebase-'.uniqid();
    $documentId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'Original', 'route' => '/'.$slug, 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, documentAggregateVersion($documentId)));

    // Draft changes name only.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'Local', 'route' => '/'.$slug, 'blocks' => []],
        expectedAggregateVersion: documentAggregateVersion($documentId),
    ));
    // Published surface changes route only (disjoint from the draft's name change).
    $bus->dispatch(new UpdateDocumentMetadata(
        documentId: $documentId,
        expectedAggregateVersion: documentAggregateVersion($documentId),
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'Original', 'route' => '/'.$slug.'-moved', 'blocks' => []],
    ));
    markDocumentDraftStale($documentId, ['route']);

    $resolution = app(StaleDraftDetector::class)->resolve(Document::TYPE, $documentId);
    expect($resolution->allowsAutoRebase())->toBeTrue(); // disjoint → auto-rebaseable

    // Until the release-publish driver wires page auto-rebase, a save over a
    // rebaseable stale draft must fail loud rather than drop the published change.
    expect(fn () => $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'Local v2', 'route' => '/'.$slug, 'blocks' => []],
        expectedAggregateVersion: documentAggregateVersion($documentId),
    )))->toThrow(LogicException::class);
});

it('reports requiresManualMerge for an overlapping stale page draft and resolves it field-by-field', function (): void {
    $slug = 'p4merge-'.uniqid();
    $documentId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    // Published page (base): name "Original".
    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: mergePageDoc($slug, 'Original'),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));

    // Publish the created state so a DocumentPublished event exists (the base the
    // draft is pinned against — draft_base_event_id tracks latestPublishedEventId).
    $bus->dispatch(new PublishDocument(
        documentId: $documentId,
        expectedAggregateVersion: documentAggregateVersion($documentId),
    ));

    // A server draft changes name -> "Local".
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: mergePageDoc($slug, 'Local'),
        expectedAggregateVersion: documentAggregateVersion($documentId),
    ));

    // Meanwhile the PUBLISHED surface changes name -> "Remote" (immediate metadata
    // edit), diverging from the draft's base WITHOUT touching the draft.
    $bus->dispatch(new UpdateDocumentMetadata(
        documentId: $documentId,
        expectedAggregateVersion: documentAggregateVersion($documentId),
        documentPayload: mergePageDoc($slug, 'Remote'),
    ));

    // The release framework marks the draft stale on the overlapping field.
    markDocumentDraftStale($documentId, ['name']);

    // The detector now requires a manual merge (both sides changed `name`).
    $resolution = app(StaleDraftDetector::class)->resolve(Document::TYPE, $documentId);
    expect($resolution->requiresManualMerge())->toBeTrue()
        ->and($resolution->surface)->not->toBeNull()
        ->and($resolution->surface->draftChangedPaths)->toContain('name')
        ->and($resolution->surface->releasedChangedPaths)->toContain('name');

    // Resolve by keeping the draft's value.
    $bus->dispatch(new ResolveDocumentDraftConflict(
        documentId: $documentId,
        fieldSelections: ['name' => 'draft'],
        expectedAggregateVersion: documentAggregateVersion($documentId),
    ));

    $eventTypes = collect(app(EventStore::class)->loadStream(Document::TYPE, $documentId))
        ->map(fn (object $event): string => $event::class)
        ->all();
    $view = DocumentView::query()->findOrFail($documentId);

    expect($eventTypes)->toContain(DraftConflictResolved::class)
        ->and($view->draft_payload['name'] ?? null)->toBe('Local')
        ->and($view->draft_stale_since)->toBeNull();
});
