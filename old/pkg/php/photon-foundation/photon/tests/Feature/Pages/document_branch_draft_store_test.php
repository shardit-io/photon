<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Events\DocumentDraftDiscarded;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\DocumentEventQuery;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;

/**
 * A1/P3a — branch-scoped page draft projection (DARK).
 *
 * No save path dispatches scoped drafts yet; these specs append the lifecycle
 * events directly (like the P1 dark test) to prove the projection + read API in
 * isolation, so P3b can wire the profile-workspace save path onto a trusted
 * foundation. A branch-scoped DocumentDraftSaved must land in its own
 * per-(document, branch) row and never disturb the single DocumentView draft
 * surface that the default workspace uses.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode([
                'type' => 'TestActor',
                'id' => 'editor-7',
                'label' => 'Casey Reviewer',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    });

    Config::set('photon.manage_middleware', []);

    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return $request->user() !== null;
        }
    });
});

/**
 * @return array<string, mixed>
 */
function branchPageDocument(string $name, string $route): array
{
    return [
        'id' => 'photon-'.Str::slug($name),
        'name' => $name,
        'route' => $route,
        'updatedAt' => '2026-06-12T12:00:00.000Z',
        'blocks' => [],
    ];
}

/**
 * Create an event-sourced default-workspace page and return its DocumentView.
 * Unique route per run: ES creation commits outside the test transaction.
 */
function createBranchTestPage(object $test, string $slug): DocumentView
{
    $test->postJson('/api/photon/v1/pages', [
        'name' => 'Branch draft page',
        'route' => '/'.$slug,
        'document' => branchPageDocument('Branch draft page', '/'.$slug),
    ])->assertCreated();

    return DocumentView::query()->where('page_key', 'page:'.$slug)->firstOrFail();
}

function appendBranchDraft(string $documentId, string $scope, array $payload): void
{
    $version = app(DocumentEventQuery::class)->latestAggregateVersion($documentId);

    app(EventStore::class)->append(
        new DocumentDraftSaved(documentId: $documentId, documentPayload: $payload, scopeId: $scope),
        Document::TYPE,
        $documentId,
        $version,
    );
}

it('derives a stable scope id and round-trips it back to (profile, branch)', function (): void {
    $profile = (string) Str::uuid7();
    $other = (string) Str::uuid7();

    $main = DocumentBranchDraftStore::scopeId($profile, 'main');

    expect($main)->toBe('branch:'.$profile.':main')
        ->and($main)->toBe(DocumentBranchDraftStore::scopeId($profile, 'main')) // deterministic
        ->and($main)->not->toBe(DocumentBranchDraftStore::scopeId($profile, 'feature-x')) // branch-distinct
        ->and($main)->not->toBe(DocumentBranchDraftStore::scopeId($other, 'main')); // profile-distinct

    expect(DocumentBranchDraftStore::parseScope($main))->toBe([$profile, 'main'])
        ->and(DocumentBranchDraftStore::parseScope(null))->toBe([null, null])
        ->and(DocumentBranchDraftStore::parseScope('not-a-branch-scope'))->toBe([null, null]);
});

it('projects a branch-scoped draft into its own row without touching the default draft surface', function (): void {
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-iso-'.uniqid();
    $view = createBranchTestPage($this, $slug);
    $documentId = (string) $view->id;
    $publishedPayload = $view->current_payload;
    $profile = (string) Str::uuid7();
    $scope = DocumentBranchDraftStore::scopeId($profile, 'main');

    appendBranchDraft($documentId, $scope, branchPageDocument('Branch draft page (WIP)', '/'.$slug));

    // The branch draft is recorded in its own scope row…
    $draft = $store->find($documentId, $scope);
    expect($draft)->not->toBeNull()
        ->and($draft->draft_payload['name'] ?? null)->toBe('Branch draft page (WIP)')
        ->and($draft->draft_aggregate_version)->not->toBeNull()
        ->and($draft->status)->toBe(Document::STATUS_DRAFT)
        ->and($draft->profile_id)->toBe($profile)
        ->and($draft->branch_name)->toBe('main');

    // …while the default DocumentView draft surface is untouched (no clobber).
    $view->refresh();
    expect($view->draft_payload)->toBeNull()
        ->and($view->current_payload)->toBe($publishedPayload)
        ->and($view->status)->toBe(Document::STATUS_PUBLISHED);
});

it('keeps one page divergent across branches', function (): void {
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-diverge-'.uniqid();
    $view = createBranchTestPage($this, $slug);
    $documentId = (string) $view->id;
    $profile = (string) Str::uuid7();
    $mainScope = DocumentBranchDraftStore::scopeId($profile, 'main');
    $featureScope = DocumentBranchDraftStore::scopeId($profile, 'feature-x');

    appendBranchDraft($documentId, $mainScope, branchPageDocument('Main copy', '/'.$slug));
    appendBranchDraft($documentId, $featureScope, branchPageDocument('Feature copy', '/'.$slug));

    expect($store->forDocument($documentId))->toHaveCount(2)
        ->and($store->find($documentId, $mainScope)->draft_payload['name'])->toBe('Main copy')
        ->and($store->find($documentId, $featureScope)->draft_payload['name'])->toBe('Feature copy');

    // Re-saving the main scope refreshes that row in place and leaves feature-x alone.
    appendBranchDraft($documentId, $mainScope, branchPageDocument('Main copy v2', '/'.$slug));

    expect($store->forDocument($documentId))->toHaveCount(2)
        ->and($store->find($documentId, $mainScope)->draft_payload['name'])->toBe('Main copy v2')
        ->and($store->find($documentId, $featureScope)->draft_payload['name'])->toBe('Feature copy');
});

it('lists every staged draft on a branch across documents', function (): void {
    $store = app(DocumentBranchDraftStore::class);
    $profile = (string) Str::uuid7();
    $mainScope = DocumentBranchDraftStore::scopeId($profile, 'main');

    $docA = (string) createBranchTestPage($this, 'branch-list-a-'.uniqid())->id;
    $docB = (string) createBranchTestPage($this, 'branch-list-b-'.uniqid())->id;

    appendBranchDraft($docA, $mainScope, branchPageDocument('A', '/a'));
    appendBranchDraft($docB, $mainScope, branchPageDocument('B', '/b'));
    // A draft on a different branch must not leak into the main listing.
    appendBranchDraft($docA, DocumentBranchDraftStore::scopeId($profile, 'feature-x'), branchPageDocument('A on feature', '/a'));

    $onMain = $store->forBranch($profile, 'main');

    expect($onMain)->toHaveCount(2)
        ->and($onMain->pluck('document_id')->all())->toEqualCanonicalizing([$docA, $docB]);
});

it('discards a branch draft without disturbing other branches or the default surface', function (): void {
    $store = app(DocumentBranchDraftStore::class);
    $slug = 'branch-discard-'.uniqid();
    $view = createBranchTestPage($this, $slug);
    $documentId = (string) $view->id;
    $profile = (string) Str::uuid7();
    $mainScope = DocumentBranchDraftStore::scopeId($profile, 'main');
    $featureScope = DocumentBranchDraftStore::scopeId($profile, 'feature-x');

    appendBranchDraft($documentId, $mainScope, branchPageDocument('Main copy', '/'.$slug));
    appendBranchDraft($documentId, $featureScope, branchPageDocument('Feature copy', '/'.$slug));

    $discardVersion = app(DocumentEventQuery::class)->latestAggregateVersion($documentId);
    app(EventStore::class)->append(
        new DocumentDraftDiscarded(documentId: $documentId, scopeId: $mainScope),
        Document::TYPE,
        $documentId,
        $discardVersion,
    );

    expect($store->exists($documentId, $mainScope))->toBeFalse()
        ->and($store->find($documentId, $featureScope)->draft_payload['name'])->toBe('Feature copy');

    $view->refresh();
    expect($view->draft_payload)->toBeNull()
        ->and($view->status)->toBe(Document::STATUS_PUBLISHED);
});

it('leaves profile-page reconcile dark by default', function (): void {
    expect(config('photon.es_profile_pages'))->toBeFalse();
});
