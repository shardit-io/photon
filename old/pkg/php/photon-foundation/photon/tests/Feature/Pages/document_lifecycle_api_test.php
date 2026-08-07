<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotRejected;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;

/**
 * Stands in for SaveDocumentDraftHandler to simulate the body writer rejecting a
 * draft body snapshot (bad/foreign temporary upload, or a body-less page) without
 * needing the temporary-upload fixture machinery. Lets the test assert the
 * controller's HTTP error contract (422, not 500) in isolation.
 */
final class RejectingDraftBodyHandler
{
    public function handle(SaveDocumentDraft $command): void
    {
        throw DocumentBodySnapshotRejected::wrongDocument();
    }
}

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

    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return $request->user() !== null;
        }
    });

    $this->actingAs(new GenericUser([
        'id' => 'editor-7',
        'name' => 'Casey Reviewer',
        'email' => 'casey@example.test',
    ]));
});

/**
 * @return array<string, mixed>
 */
function lifecyclePageDocument(string $id, string $name, string $route): array
{
    return [
        'id' => $id,
        'name' => $name,
        'route' => $route,
        'updatedAt' => '2026-05-19T12:00:00.000Z',
        'blocks' => [],
    ];
}

/**
 * Create an event-sourced page in the default workspace and return its
 * projected DocumentView. Unique route per run: event-sourced creation commits
 * outside the test transaction, so a fixed route collides with prior residue.
 */
function createLifecyclePage(object $test, string $slug): DocumentView
{
    $test->postJson('/api/photon/v1/pages', [
        'name' => 'Lifecycle page',
        'route' => '/'.$slug,
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page', '/'.$slug),
    ])->assertCreated();

    return DocumentView::query()->where('page_key', 'page:'.$slug)->firstOrFail();
}

it('drives a page through the draft -> publish -> discard lifecycle without disturbing the published surface', function (): void {
    $slug = 'lifecycle-'.uniqid();
    $view = createLifecyclePage($this, $slug);
    $documentId = (string) $view->id;
    $publishedPayload = $view->current_payload;
    $publishedVersion = (int) $view->aggregate_version;

    // State before any server draft: published, no draft, head version echoed.
    $state = $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')->assertOk();
    $state->assertJsonPath('document.status', Document::STATUS_PUBLISHED)
        ->assertJsonPath('editorState.has_server_draft', false)
        ->assertJsonPath('editorState.expected_aggregate_version', $publishedVersion);

    // Save a server draft with changed metadata + a hero block.
    $draftPayload = lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (WIP)', '/'.$slug);
    $draftPayload['blocks'] = [
        ['id' => 'hero', 'type' => 'hero', 'props' => ['title' => 'Draft headline']],
    ];

    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => $draftPayload,
        'expected_aggregate_version' => $publishedVersion,
    ])->assertOk()->assertJsonPath('ok', true);

    // State now shows the draft divergence while the published surface holds.
    $afterDraft = $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')->assertOk();
    $afterDraft->assertJsonPath('editorState.has_server_draft', true)
        ->assertJsonPath('document.status', Document::STATUS_PUBLISHED)
        ->assertJsonPath('document.draftPayload.name', 'Lifecycle page (WIP)')
        ->assertJsonPath('document.currentPayload.name', 'Lifecycle page');

    $view->refresh();
    expect($view->draft_payload)->toBeArray()
        ->and($view->current_payload)->toBe($publishedPayload)
        ->and($view->document_payload['name'] ?? null)->toBe('Lifecycle page')
        ->and($view->status)->toBe(Document::STATUS_PUBLISHED);

    // Public resolution still serves the PUBLISHED metadata, never the draft.
    $this->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$slug))
        ->assertOk()
        ->assertJsonPath('document.name', 'Lifecycle page');

    // Publish: the draft becomes the live surface. The event-store head moved
    // past the projection's current-version column when the draft was saved, so
    // read the authoritative expected version from the state endpoint.
    $draftVersion = (int) $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')
        ->json('editorState.expected_aggregate_version');
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/publish', [
        'expected_aggregate_version' => $draftVersion,
    ])->assertOk()->assertJsonPath('ok', true);

    $view->refresh();
    expect($view->status)->toBe(Document::STATUS_PUBLISHED)
        ->and($view->draft_payload)->toBeNull()
        ->and($view->current_payload['name'] ?? null)->toBe('Lifecycle page (WIP)')
        ->and($view->document_payload['name'] ?? null)->toBe('Lifecycle page (WIP)');

    // Public resolution now serves the NEW published payload.
    $this->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$slug))
        ->assertOk()
        ->assertJsonPath('document.name', 'Lifecycle page (WIP)');

    // Open a fresh draft, then discard it — the published surface is untouched.
    $headVersion = (int) $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')
        ->json('editorState.expected_aggregate_version');
    $discardablePayload = lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (scratch)', '/'.$slug);

    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => $discardablePayload,
        'expected_aggregate_version' => $headVersion,
    ])->assertOk();

    $view->refresh();
    expect($view->draft_payload)->toBeArray();
    $draftHeadVersion = (int) $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')
        ->json('editorState.expected_aggregate_version');

    $this->deleteJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'expected_aggregate_version' => $draftHeadVersion,
    ])->assertOk()->assertJsonPath('ok', true);

    $view->refresh();
    expect($view->draft_payload)->toBeNull()
        ->and($view->status)->toBe(Document::STATUS_PUBLISHED)
        ->and($view->current_payload['name'] ?? null)->toBe('Lifecycle page (WIP)');

    $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')
        ->assertOk()
        ->assertJsonPath('editorState.has_server_draft', false);
});

it('returns a 409 concurrency envelope when a draft is saved against a stale expected version', function (): void {
    $slug = 'conflict-'.uniqid();
    $view = createLifecyclePage($this, $slug);
    $documentId = (string) $view->id;
    $publishedVersion = (int) $view->aggregate_version;

    // First draft at the correct head — moves the head forward.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (v1)', '/'.$slug),
        'expected_aggregate_version' => $publishedVersion,
    ])->assertOk();

    // A second draft replaying the now-stale published version is a conflict.
    $response = $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (v2)', '/'.$slug),
        'expected_aggregate_version' => $publishedVersion,
    ])->assertStatus(409);

    $response->assertJsonPath('ok', false)
        ->assertJsonPath('conflict.kind', 'concurrency')
        ->assertJsonPath('conflict.aggregateType', Document::TYPE)
        ->assertJsonPath('conflict.aggregateId', $documentId)
        ->assertJsonPath('conflict.expectedAggregateVersion', $publishedVersion);

    // The stale write left the first draft intact — nothing was clobbered.
    $view->refresh();
    expect($view->draft_payload['name'] ?? null)->toBe('Lifecycle page (v1)');
});

it('forbids every page-studio endpoint when the authorizer denies management', function (): void {
    $slug = 'forbidden-'.uniqid();
    $view = createLifecyclePage($this, $slug);
    $documentId = (string) $view->id;

    // Deny management for subsequent requests (the page was created above while
    // the permissive beforeEach authorizer was still bound).
    app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
    {
        public function canManage(Request $request, string $documentKey): bool
        {
            return false;
        }
    });

    $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/state')->assertForbidden();
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Nope', '/'.$slug),
    ])->assertForbidden();
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/publish', [])->assertForbidden();
    $this->deleteJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [])->assertForbidden();
    $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/conflict')->assertForbidden();
});

it('rejects malformed page-studio requests with 422 validation errors', function (): void {
    $slug = 'invalid-'.uniqid();
    $view = createLifecyclePage($this, $slug);
    $documentId = (string) $view->id;

    // saveDraft requires a document metadata payload.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['document']);

    // P2 is metadata-only: a draft body snapshot is prohibited (it would be lost
    // on publish until the per-draft body machinery lands in a later phase).
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page', '/'.$slug),
        'bodySnapshot' => ['locale' => 'en', 'temporaryUploadId' => 'tmp-1'],
    ])->assertStatus(422)->assertJsonValidationErrors(['bodySnapshot']);

    // resolveConflict requires field_selections.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/conflict/resolve', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['field_selections']);
});

it('lifts the bodySnapshot 422 and accepts the {locale, blocks} or {locale, temporaryUploadId} channel when es_draft_body is on', function (): void {
    // A1/P5/P3b + P4-profile producer — with the draft-body flag on, a bodySnapshot
    // is no longer PROHIBITED: it accepts EITHER a server-snapshot `blocks` channel
    // (the studio sends raw canvas blocks, encoded server-side) OR a
    // `temporaryUploadId`. A snapshot carrying NEITHER errors on `bodySnapshot`.
    Config::set('photon.es_draft_body', true);
    // The blocks channel persists a body blob — give it a faked permanent disk.
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('photon.versioned_state.files.driver', 'local');
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Storage::fake('blob-permanent');

    $slug = 'draftbody-'.uniqid();
    $documentId = (string) createLifecyclePage($this, $slug)->id;

    // Neither channel (locale only) → a clean 422 on `bodySnapshot`.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (WIP)', '/'.$slug),
        'bodySnapshot' => ['locale' => 'en'],
    ])->assertStatus(422)->assertJsonValidationErrors(['bodySnapshot']);

    // An empty bodySnapshot {} also 422s (min:1) rather than being silently dropped.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (WIP)', '/'.$slug),
        'bodySnapshot' => [],
    ])->assertStatus(422)->assertJsonValidationErrors(['bodySnapshot']);

    // The `blocks` channel (the studio producer) is accepted end-to-end: the server
    // synthesizes the snapshot and provisions the draft body.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (WIP)', '/'.$slug),
        'bodySnapshot' => [
            'locale' => 'en',
            'blocks' => [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Drafted body']]],
        ],
    ])->assertSuccessful();
});

it('maps a rejected draft body snapshot to a clean 422, not a 500', function (): void {
    // A1/P5/P3b — a rejected draft body (bad/foreign temporary upload, or a
    // body-less page) must surface as 422, matching the immediate-save writer
    // (SavePhotonPageController) — never a 500. Swap the handler to raise the
    // domain exception in isolation from the temporary-upload fixture machinery.
    Config::set('photon.es_draft_body', true);

    $slug = 'draftbody-reject-'.uniqid();
    $documentId = (string) createLifecyclePage($this, $slug)->id;

    app(CommandBus::class)->register(SaveDocumentDraft::class, RejectingDraftBodyHandler::class);

    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/draft', [
        'document' => lifecyclePageDocument('photon-'.$slug, 'Lifecycle page (WIP)', '/'.$slug),
        'bodySnapshot' => ['locale' => 'en', 'temporaryUploadId' => 'tmp-foreign'],
    ])->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('code', 'document_body_snapshot_rejected');
});

it('reports no draft conflict to resolve in the default workspace (clean 409, not 500)', function (): void {
    $slug = 'noconflict-'.uniqid();
    $view = createLifecyclePage($this, $slug);
    $documentId = (string) $view->id;

    // No merge-surface provider exists for pages yet, so there is never a manual
    // conflict — the endpoint returns a clean 409 instead of throwing a 500.
    $this->postJson('/api/page-studio/v1/pages/'.$documentId.'/conflict/resolve', [
        'field_selections' => ['name' => 'draft'],
    ])->assertStatus(409)->assertJsonPath('code', 'no_conflict_to_resolve');

    // The conflict surface reports no stale draft.
    $this->getJson('/api/page-studio/v1/pages/'.$documentId.'/conflict')
        ->assertOk()
        ->assertJsonPath('staleDraft', null);
});
