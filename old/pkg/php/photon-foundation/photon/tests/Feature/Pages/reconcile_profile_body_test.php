<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\Workspace\PhotonWorkspace;

/**
 * A1 backfill foundation — the flag-agnostic `reconcileProfileBody` that both the
 * save path (best-effort) and the `photon:profile-body:reconcile` command drive.
 * Exercised directly (no profile-manager harness needed; it takes the document).
 */
beforeEach(function (): void {
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('photon.versioned_state.files.driver', 'local');
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Storage::fake('blob-permanent');
});

/** @param array<int, array<string, mixed>> $blocks */
function rpbDoc(array $blocks): PhotonDocumentData
{
    // Fixed updatedAt so re-reconciles produce identical metadata (the real backfill
    // reads a stable updatedAt from the committed tree, not a fresh now()).
    return PhotonDocumentData::createFromPayload([
        'id' => 'home', 'name' => 'Home', 'route' => '/', 'updatedAt' => '2026-06-12T00:00:00.000Z', 'blocks' => $blocks,
    ]);
}

/** @return array<int, array<string, mixed>> */
function rpbBlocks(string $title): array
{
    return [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];
}

function rpbReconcile(PhotonWorkspace $ws, PhotonDocumentData $doc, bool $dryRun = false): string
{
    return app(PhotonPageManager::class)->reconcileProfileBody($ws, 'home', $doc, null, $dryRun);
}

function rpbBodyEvents(string $bodyAggregateId): int
{
    return DB::table(EventStore::TABLE)->where('aggregate_type', 'document_body')->where('aggregate_id', $bodyAggregateId)->count();
}

$ws = fn (): PhotonWorkspace => new PhotonWorkspace(profileId: 'p', branch: 'main');

it('creates the shadow with body on first reconcile', function () use ($ws): void {
    expect(rpbReconcile($ws(), rpbDoc(rpbBlocks('V1'))))->toBe('created');

    $view = DocumentView::query()->find(ProfileShadowDocument::documentId('p', 'home'));
    expect($view)->not->toBeNull();

    $bodyView = DocumentBodyView::query()->find($view->body_aggregate_id);
    expect($bodyView->locale_snapshots['en']['checksum'] ?? null)->toBeString();
});

it('reports unchanged and appends no event on an identical re-reconcile', function () use ($ws): void {
    rpbReconcile($ws(), rpbDoc(rpbBlocks('Stable')));
    $bodyAgg = (string) DocumentView::query()->whereKey(ProfileShadowDocument::documentId('p', 'home'))->value('body_aggregate_id');
    $before = rpbBodyEvents($bodyAgg);

    expect(rpbReconcile($ws(), rpbDoc(rpbBlocks('Stable'))))->toBe('unchanged')
        ->and(rpbBodyEvents($bodyAgg))->toBe($before);
});

it('reports updated and appends a body event when the body changes', function () use ($ws): void {
    rpbReconcile($ws(), rpbDoc(rpbBlocks('V1')));
    $bodyAgg = (string) DocumentView::query()->whereKey(ProfileShadowDocument::documentId('p', 'home'))->value('body_aggregate_id');
    $before = rpbBodyEvents($bodyAgg);

    expect(rpbReconcile($ws(), rpbDoc(rpbBlocks('V2'))))->toBe('updated')
        ->and(rpbBodyEvents($bodyAgg))->toBe($before + 1);
});

it('dry-run reports the planned create without writing anything', function () use ($ws): void {
    expect(rpbReconcile($ws(), rpbDoc(rpbBlocks('V1')), dryRun: true))->toBe('created')
        ->and(DocumentView::query()->whereKey(ProfileShadowDocument::documentId('p', 'home'))->exists())->toBeFalse();
});

it('dry-run reports unchanged for an already-reconciled page', function () use ($ws): void {
    rpbReconcile($ws(), rpbDoc(rpbBlocks('Stable')));
    $bodyAgg = (string) DocumentView::query()->whereKey(ProfileShadowDocument::documentId('p', 'home'))->value('body_aggregate_id');
    $before = rpbBodyEvents($bodyAgg);

    expect(rpbReconcile($ws(), rpbDoc(rpbBlocks('Stable')), dryRun: true))->toBe('unchanged')
        ->and(rpbBodyEvents($bodyAgg))->toBe($before);
});

it('skips a non-profile workspace', function (): void {
    expect(rpbReconcile(new PhotonWorkspace(profileId: null, branch: 'main'), rpbDoc(rpbBlocks('V1'))))->toBe('skipped')
        ->and(DocumentView::query()->count())->toBe(0);
});
