<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\AppendDocumentBody;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\DocumentBodyWriter;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\EventSourcedStaticPageRepository;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;

/**
 * A1/P5 (P3a) — per-draft BODY on the event-sourced page lifecycle. A page draft
 * may point at a SEPARATE DocumentBody aggregate (a distinct draft body). Behind
 * `es_draft_body`, PUBLISH re-points body_ref at that aggregate (an additional
 * DocumentBodyRebound) so the published body becomes the draft's body. With the
 * flag off — or when no distinct draft body exists — publish is byte-identical to
 * before and the served body never moves. The serve path is UNTOUCHED (it resolves
 * body via body_ref_id), so a draft body is dark until publish.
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
    Config::set('filesystems.disks.blob-permanent', [
        'driver' => 'local',
        'root' => storage_path('framework/testing/disks/blob-permanent'),
        'url' => 'https://example.test/blob-permanent',
    ]);
    Config::set('photon.versioned_state.files.driver', 'local');
    Config::set('photon.versioned_state.files.permanent_disk', 'blob-permanent');
    Storage::fake('blob-permanent');
});

/** @return array<int, array<string, mixed>> */
function draftBodyBlocks(string $title): array
{
    return [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];
}

function draftBodySnapshot(array $blocks): DocumentBodySnapshotInput
{
    return DocumentBodySnapshotInput::fromServerSnapshot('en', app(YDocSnapshotter::class)->encodeBlocks($blocks));
}

/**
 * Provision a published page (published body = $publishedBlocks in body aggregate 1)
 * plus a SECOND body aggregate holding $draftBlocks, then open a server draft that
 * points at the second aggregate when $withDraftBody is true (otherwise a
 * metadata-only draft). Returns [documentId, publishedBodyAggregateId,
 * draftBodyAggregateId, pageKey].
 *
 * @param  array<int, array<string, mixed>>  $publishedBlocks
 * @param  array<int, array<string, mixed>>  $draftBlocks
 * @return array{0:string,1:string,2:string,3:string}
 */
function setupDraftBodyDoc(array $publishedBlocks, array $draftBlocks, bool $withDraftBody = true): array
{
    $slug = 'p5a-'.uniqid();
    $documentId = (string) Str::uuid7();
    $publishedBodyId = (string) Str::uuid7();
    $referenceId = (string) Str::uuid7();
    $draftBodyId = (string) Str::uuid7();

    $bus = app(CommandBus::class);

    // Published document + body aggregate 1 (the served body).
    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'P5a page', 'route' => '/'.$slug, 'blocks' => []],
        bodyAggregateId: $publishedBodyId,
        bodyReferenceId: $referenceId,
        initialBodySnapshot: draftBodySnapshot($publishedBlocks),
    ));

    // A SEPARATE draft body aggregate holding different blocks (dark — nothing
    // points at it yet).
    $bus->dispatch(new AppendDocumentBody(
        documentId: $documentId,
        bodyAggregateId: $draftBodyId,
        bodySnapshot: draftBodySnapshot($draftBlocks),
    ));

    // Open a server draft. With a draft body it carries the distinct draft body
    // aggregate id (what a later write-side slice will populate from a bodySnapshot).
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(EventStore::class)->append(
        new DocumentDraftSaved(
            documentId: $documentId,
            documentPayload: ['id' => 'photon-'.$slug, 'name' => 'P5a page (WIP)', 'route' => '/'.$slug, 'blocks' => []],
            draftBodyAggregateId: $withDraftBody ? $draftBodyId : null,
        ),
        Document::TYPE,
        $documentId,
        $version,
    );

    return [$documentId, $publishedBodyId, $draftBodyId, 'page:'.$slug];
}

/** @return array<int, array<string, mixed>> */
function servedDraftBodyBlocks(string $documentId): array
{
    $view = DocumentView::query()->findOrFail($documentId);
    $blocks = app(EventSourcedStaticPageRepository::class)->assemble($view, 'en')->toArray()['blocks'] ?? [];

    return is_array($blocks) ? $blocks : [];
}

function publishDraftBody(string $documentId): void
{
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new PublishDocument($documentId, $version));
}

/**
 * Provision a published page whose body lives in ONE body aggregate (no
 * pre-wired draft body). P3b's SaveDocumentDraft provisions the draft body
 * itself from a body snapshot.
 *
 * @param  array<int, array<string, mixed>>  $publishedBlocks
 * @return array{0:string,1:string,2:string} [documentId, publishedBodyAggregateId, pageKey]
 */
function setupPublishedPageWithBody(array $publishedBlocks): array
{
    $slug = 'p3b-'.uniqid();
    $documentId = (string) Str::uuid7();
    $publishedBodyId = (string) Str::uuid7();
    $referenceId = (string) Str::uuid7();

    app(CommandBus::class)->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: ['id' => 'photon-'.$slug, 'name' => 'P3b page', 'route' => '/'.$slug, 'blocks' => []],
        bodyAggregateId: $publishedBodyId,
        bodyReferenceId: $referenceId,
        initialBodySnapshot: draftBodySnapshot($publishedBlocks),
    ));

    return [$documentId, $publishedBodyId, 'page:'.$slug];
}

/** Drive the REAL SaveDocumentDraft command with a body snapshot; returns the draft body aggregate id (or null). */
function saveDocumentDraftWithBody(string $documentId, string $name, array $draftBlocks): ?string
{
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'photon-wip', 'name' => $name, 'route' => '/wip', 'blocks' => []],
        expectedAggregateVersion: $version,
        bodySnapshot: draftBodySnapshot($draftBlocks),
    ));

    $descriptor = app(DocumentAggregateHydrator::class)->load($documentId)->draftBodyDescriptor();

    return is_array($descriptor) && is_string($descriptor['body_aggregate_id'] ?? null)
        ? $descriptor['body_aggregate_id']
        : null;
}

it('provisions a DISTINCT draft body aggregate from a save-draft body snapshot and serves it on publish (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    [$documentId, $publishedBodyId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));

    $draftBodyId = saveDocumentDraftWithBody($documentId, 'P3b (WIP)', draftBodyBlocks('Drafted'));

    // The save provisioned a real, distinct draft body aggregate and stamped its id.
    expect($draftBodyId)->not->toBeNull()
        ->and($draftBodyId)->not->toBe($publishedBodyId)
        ->and(DocumentBodyView::query()->find($draftBodyId))->not->toBeNull();

    // Pre-publish: draft body is dark — the published body is still served.
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published');

    publishDraftBody($documentId);

    // Publish re-points body_ref at the provisioned draft body → served body is the draft's.
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($draftBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Drafted');
});

it('reuses the SAME draft body aggregate across successive draft saves (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    [$documentId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));

    // Count delta (not a global count) — event-sourced creation commits outside the
    // test transaction, so DocumentBodyView rows accumulate across tests; the DELTA
    // from just-after-setup is the only reliable cardinality signal.
    $bodiesBefore = DocumentBodyView::query()->count();

    $first = saveDocumentDraftWithBody($documentId, 'WIP A', draftBodyBlocks('Draft A'));
    $second = saveDocumentDraftWithBody($documentId, 'WIP B', draftBodyBlocks('Draft B'));

    // No fresh orphan per save: the draft body aggregate id is stable, EXACTLY ONE
    // new body aggregate was minted across both saves, and the latest content wins.
    expect($first)->not->toBeNull()
        ->and($second)->toBe($first)
        ->and(DocumentBodyView::query()->count() - $bodiesBefore)->toBe(1);

    publishDraftBody($documentId);
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($first)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Draft B');
});

it('keeps the draft metadata-only when es_draft_body is off even if a body snapshot is provided', function (): void {
    Config::set('photon.es_draft_body', false);
    [$documentId, $publishedBodyId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));

    $draftBodyId = saveDocumentDraftWithBody($documentId, 'WIP', draftBodyBlocks('Drafted'));

    // Flag off → handler ignores the body; draft descriptor stays the current body.
    expect($draftBodyId)->toBe($publishedBodyId);

    publishDraftBody($documentId);
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published');
});

it('re-points the served body at the draft body aggregate on publish (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    [$documentId, $publishedBodyId, $draftBodyId] = setupDraftBodyDoc(draftBodyBlocks('Published'), draftBodyBlocks('Drafted'));

    // Before publish: the draft body is dark, the published body is served.
    expect(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published')
        ->and((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId);

    publishDraftBody($documentId);

    // After publish: body_ref moved to the draft aggregate; the served body is the draft's.
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($draftBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Drafted');
});

it('leaves the served body on the published aggregate when the flag is off', function (): void {
    Config::set('photon.es_draft_body', false);
    [$documentId, $publishedBodyId] = setupDraftBodyDoc(draftBodyBlocks('Published'), draftBodyBlocks('Drafted'));

    publishDraftBody($documentId);

    // No rebound: the published body aggregate (and served body) is unchanged.
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published')
        // The metadata publish still happened (proves the flag only gates the rebound).
        ->and(DocumentView::query()->findOrFail($documentId)->current_payload['name'] ?? null)->toBe('P5a page (WIP)');
});

it('does NOT rebound on publish for a metadata-only draft (no distinct draft body)', function (): void {
    Config::set('photon.es_draft_body', true);
    [$documentId, $publishedBodyId] = setupDraftBodyDoc(draftBodyBlocks('Published'), draftBodyBlocks('Unused'), withDraftBody: false);

    publishDraftBody($documentId);

    // draftBodyAggregateId was null → draft body descriptor == current → no-op guard
    // skips the rebound; the served body stays on the published aggregate.
    expect((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published');
});

it('discard leaves the published body on the original aggregate (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    [$documentId, $publishedBodyId] = setupDraftBodyDoc(draftBodyBlocks('Published'), draftBodyBlocks('Drafted'));

    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new DiscardDocumentDraft($documentId, $version));

    $view = DocumentView::query()->findOrFail($documentId);
    expect((string) $view->body_aggregate_id)->toBe($publishedBodyId)
        ->and($view->draft_payload)->toBeNull()
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published');
});

// --- P3c: reclaim abandoned draft body blob storage ---

/** Configure a faked archive disk so superseded/abandoned snapshots actually move. */
function fakeArchiveStorage(): void
{
    Config::set('photon.versioned_state.partitions.archive_storage.disk', 'blob-archive');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', 'archive');
    Storage::fake('blob-archive');
}

function permanentBlobCount(): int
{
    return count(Storage::disk('blob-permanent')->allFiles());
}

function archiveBlobCount(): int
{
    return count(Storage::disk('blob-archive')->allFiles());
}

it('archives an abandoned draft body aggregate blob and removes the live blob (reclaim mechanism)', function (): void {
    Config::set('photon.es_draft_body', true);
    fakeArchiveStorage();

    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    app(CommandBus::class)->dispatch(new AppendDocumentBody($documentId, $bodyAggregateId, draftBodySnapshot(draftBodyBlocks('Orphan'))));

    $permBefore = permanentBlobCount();
    $archBefore = archiveBlobCount();

    // Direct call runs the afterCommit hook synchronously (no open transaction).
    app(DocumentBodyWriter::class)->archiveAbandonedDraftBody($bodyAggregateId);

    expect(permanentBlobCount())->toBe($permBefore - 1)
        ->and(archiveBlobCount())->toBe($archBefore + 1);
});

it('archives EVERY locale snapshot of a multi-locale abandoned draft body', function (): void {
    Config::set('photon.es_draft_body', true);
    fakeArchiveStorage();

    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $snap = fn (string $locale, string $title): DocumentBodySnapshotInput => DocumentBodySnapshotInput::fromServerSnapshot(
        $locale,
        app(YDocSnapshotter::class)->encodeBlocks(draftBodyBlocks($title)),
    );

    // One body aggregate carrying TWO locale snapshots.
    app(CommandBus::class)->dispatch(new AppendDocumentBody($documentId, $bodyAggregateId, $snap('en', 'Orphan EN')));
    app(CommandBus::class)->dispatch(new AppendDocumentBody($documentId, $bodyAggregateId, $snap('fr', 'Orphan FR')));

    $permBefore = permanentBlobCount();
    $archBefore = archiveBlobCount();

    app(DocumentBodyWriter::class)->archiveAbandonedDraftBody($bodyAggregateId);

    // BOTH locales reclaimed (the per-locale loop does not stop at the first).
    expect(permanentBlobCount())->toBe($permBefore - 2)
        ->and(archiveBlobCount())->toBe($archBefore + 2);
});

it('keeps the live blob when no archive disk is configured (safe no-op)', function (): void {
    Config::set('photon.es_draft_body', true);
    Config::set('photon.versioned_state.partitions.archive_storage.disk', '');
    Config::set('photon.versioned_state.partitions.archive_storage.prefix', '');

    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    app(CommandBus::class)->dispatch(new AppendDocumentBody($documentId, $bodyAggregateId, draftBodySnapshot(draftBodyBlocks('Kept'))));

    $permBefore = permanentBlobCount();
    app(DocumentBodyWriter::class)->archiveAbandonedDraftBody($bodyAggregateId);

    // Unconfigured archive → retainedUnconfigured → the live blob is never deleted.
    expect(permanentBlobCount())->toBe($permBefore);
});

it('reclaims the abandoned draft body blob on discard (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    fakeArchiveStorage();
    [$documentId, $publishedBodyId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));
    $draftBodyId = saveDocumentDraftWithBody($documentId, 'WIP', draftBodyBlocks('Drafted'));
    expect($draftBodyId)->not->toBeNull();

    $archBefore = archiveBlobCount();
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new DiscardDocumentDraft($documentId, $version));

    // The discarded draft body's blob was archived (recoverable); the published
    // body is untouched and still serves.
    expect(archiveBlobCount())->toBe($archBefore + 1)
        ->and((string) DocumentView::query()->findOrFail($documentId)->body_aggregate_id)->toBe($publishedBodyId)
        ->and(servedDraftBodyBlocks($documentId)[0]['props']['title'] ?? null)->toBe('Published');
});

it('reclaims the prior draft body blob when a metadata-only save abandons it (flag on)', function (): void {
    Config::set('photon.es_draft_body', true);
    fakeArchiveStorage();
    [$documentId, $publishedBodyId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));
    $draftBodyId = saveDocumentDraftWithBody($documentId, 'WIP body', draftBodyBlocks('Drafted'));

    $archBefore = archiveBlobCount();

    // Metadata-only save (no body) abandons the distinct draft body.
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'photon-meta', 'name' => 'WIP meta', 'route' => '/meta', 'blocks' => []],
        expectedAggregateVersion: $version,
    ));

    $descriptor = app(DocumentAggregateHydrator::class)->load($documentId)->draftBodyDescriptor();
    expect($descriptor['body_aggregate_id'] ?? null)->toBe($publishedBodyId) // draft reverted to the published body
        ->and($descriptor['body_aggregate_id'] ?? null)->not->toBe($draftBodyId)
        ->and(archiveBlobCount())->toBe($archBefore + 1); // the abandoned draft body blob was reclaimed
});

it('does NOT reclaim a draft body on discard when the flag is off', function (): void {
    Config::set('photon.es_draft_body', true); // flag on to PROVISION the draft body
    fakeArchiveStorage();
    [$documentId] = setupPublishedPageWithBody(draftBodyBlocks('Published'));
    saveDocumentDraftWithBody($documentId, 'WIP', draftBodyBlocks('Drafted'));

    Config::set('photon.es_draft_body', false); // flag off at discard time
    $archBefore = archiveBlobCount();
    $version = app(DocumentAggregateHydrator::class)->load($documentId)->version();
    app(CommandBus::class)->dispatch(new DiscardDocumentDraft($documentId, $version));

    expect(archiveBlobCount())->toBe($archBefore); // no reclamation when the flag is off
});
