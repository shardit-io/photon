<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;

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
function darkPageDocument(string $id, string $name, string $route): array
{
    return [
        'id' => $id,
        'name' => $name,
        'route' => $route,
        'updatedAt' => '2026-05-19T12:00:00.000Z',
        'blocks' => [],
    ];
}

it('seeds current_payload and published status when a default-workspace page is created', function (): void {
    // Unique route per run: event-sourced page creation commits outside the test
    // transaction, so a fixed route would collide with residue from prior runs.
    $slug = 'dark-created-'.uniqid();
    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Dark draft page',
        'route' => '/'.$slug,
        'document' => darkPageDocument('photon-'.$slug, 'Dark draft page', '/'.$slug),
    ])->assertCreated();

    $view = DocumentView::query()->where('page_key', 'page:'.$slug)->firstOrFail();

    expect($view->status)->toBe(Document::STATUS_PUBLISHED)
        ->and($view->current_payload)->toBeArray()
        ->and($view->current_payload['route'] ?? null)->toBe('/'.$slug)
        ->and($view->document_payload['route'] ?? null)->toBe('/'.$slug)
        ->and($view->draft_payload)->toBeNull();
});

it('records a server draft (dark) without disturbing the published surface', function (): void {
    $slug = 'draft-surface-'.uniqid();
    $this->postJson('/api/photon/v1/pages', [
        'name' => 'Draft surface page',
        'route' => '/'.$slug,
        'document' => darkPageDocument('photon-'.$slug, 'Draft surface page', '/'.$slug),
    ])->assertCreated();

    $view = DocumentView::query()->where('page_key', 'page:'.$slug)->firstOrFail();
    $documentId = (string) $view->id;
    $publishedPayload = $view->current_payload;
    $publishedVersion = (int) $view->aggregate_version;

    // Append a server draft directly through the event store. Nothing in the
    // writer path dispatches this yet — Phase 1 only proves the lifecycle wiring.
    $draftPayload = darkPageDocument('photon-'.$slug, 'Draft surface page (WIP)', '/'.$slug);
    $draftPayload['blocks'] = [
        ['id' => 'hero', 'type' => 'hero', 'props' => ['title' => 'Draft headline']],
    ];

    app(EventStore::class)->append(
        new DocumentDraftSaved(
            documentId: $documentId,
            documentPayload: $draftPayload,
        ),
        Document::TYPE,
        $documentId,
        $publishedVersion,
    );

    $view->refresh();

    // The draft is recorded...
    expect($view->draft_payload)->toBeArray()
        ->and($view->draft_payload['name'] ?? null)->toBe('Draft surface page (WIP)')
        ->and($view->draft_payload['blocks'][0]['props']['title'] ?? null)->toBe('Draft headline')
        ->and($view->draft_aggregate_version)->not->toBeNull();

    // ...while the published surface is untouched.
    expect($view->current_payload)->toBe($publishedPayload)
        ->and($view->document_payload['name'] ?? null)->toBe('Draft surface page')
        ->and($view->status)->toBe(Document::STATUS_PUBLISHED);

    // Public resolution still serves the PUBLISHED metadata, never the draft.
    $resolved = $this->getJson('/api/photon/v1/pages/resolve?path='.rawurlencode('/'.$slug))
        ->assertOk();

    $resolved->assertJsonPath('document.name', 'Draft surface page');
    expect($resolved->json('document.blocks'))->toBe([]);
});
