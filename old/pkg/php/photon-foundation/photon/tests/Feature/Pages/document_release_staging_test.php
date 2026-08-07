<?php

declare(strict_types=1);

use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A1/A2 — "add a page to a release". SaveDocumentDraft now honours releaseId:
 * the draft is appended RELEASE-SCOPED (the DocumentReleasePreviewDriver caches
 * a release preview) without touching the page's live surface or local draft.
 * This is the command path the A2 release composer drives; it mirrors
 * SavePublicationDraftHandler's release branch.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'stager-9', 'label' => 'Sam'], JSON_THROW_ON_ERROR);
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
function stagePagePayload(string $slug, string $name): array
{
    return ['id' => 'photon-'.$slug, 'name' => $name, 'route' => '/'.$slug, 'blocks' => []];
}

function stagePageLiveVersion(string $documentId): int
{
    $version = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

function seedStagePage(string $documentId, string $slug, string $name): void
{
    $bus = app(CommandBus::class);

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: stagePagePayload($slug, $name),
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, stagePageLiveVersion($documentId)));
}

it('stages a page into a draft release without touching the live surface or a local draft', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'stage-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');
    $store->append(Release::create('Compose release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Staged into release'),
        expectedAggregateVersion: 0, // release-scoped version starts at 0
        releaseId: $releaseId,
    ));

    $view = DocumentView::query()->findOrFail($documentId);
    $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, Document::TYPE, $documentId), false);

    expect($view->current_payload['name'] ?? null)->toBe('Live')          // live untouched
        ->and($view->draft_payload)->toBeNull()                           // no local draft created
        ->and($view->release_payload['release_id'] ?? null)->toBe($releaseId)
        ->and($view->release_payload['payload']['name'] ?? null)->toBe('Staged into release')
        ->and($releaseEvents)->toHaveCount(1)
        ->and(DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->value('version'))->toBe(1)
        ->and(DB::table('release_contents')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->count())->toBe(1);
});

it('stages the page CURRENT payload as-is when no document is supplied (one-click add to release)', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'asis-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live published');
    $store->append(Release::create('As-is release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    // Empty document payload = "add this page to the release as-is".
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: [],
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));

    expect(DocumentView::query()->findOrFail($documentId)->release_payload['payload']['name'] ?? null)
        ->toBe('Live published');
});

it('does not clobber a staged edit when re-adding the same page as-is (idempotent one-click)', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'noclobber-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live published');
    $store->append(Release::create('No-clobber release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    // Stage an EDIT into the release (explicit document).
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Edited in release'),
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));

    // One-click "add as-is" for the SAME release — must be a no-op, NOT a re-stage
    // of the published payload over the edit.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: [],
        expectedAggregateVersion: 1,
        releaseId: $releaseId,
    ));

    expect(DocumentView::query()->findOrFail($documentId)->release_payload['payload']['name'] ?? null)
        ->toBe('Edited in release') // edit preserved, not clobbered to "Live published"
        ->and(DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_id', $documentId)
            ->value('version'))->toBe(1); // no second append
});

it('advances the release-scoped version on a second stage of the same page', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'restage-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');
    $store->append(Release::create('Restage release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'First staged'),
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Second staged'),
        expectedAggregateVersion: 1,
        releaseId: $releaseId,
    ));

    $view = DocumentView::query()->findOrFail($documentId);

    expect($view->release_payload['payload']['name'] ?? null)->toBe('Second staged')
        ->and(DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->value('version'))->toBe(2);
});

it('rejects staging into a cancelled or published release', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'nondraft-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');
    $store->append(Release::create('Cancelled release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $store->append($release->cancel('stop'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    expect(fn () => $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Should fail'),
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    )))->toThrow(HttpException::class);
});

it('allows staging into a scheduled (still-open) release', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'scheduled-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');
    $store->append(Release::create('Scheduled release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $store->append(
        $release->schedule(new DateTimeImmutable('+1 day')),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 1,
    );

    // A scheduled release is mutable until it fires, so staging must succeed.
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Staged into scheduled'),
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));

    expect(DocumentView::query()->findOrFail($documentId)->release_payload['payload']['name'] ?? null)
        ->toBe('Staged into scheduled');
});

it('refuses to stage a page that is already staged in another release', function (): void {
    $store = app(EventStore::class);
    $bus = app(CommandBus::class);
    $slug = 'twostage-'.uniqid();
    $documentId = (string) Str::uuid7();
    $firstReleaseId = (string) Str::uuid7();
    $secondReleaseId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');
    $store->append(Release::create('First'), Release::TYPE, $firstReleaseId, expectedAggregateVersion: 0);
    $store->append(Release::create('Second'), Release::TYPE, $secondReleaseId, expectedAggregateVersion: 0);

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'In first release'),
        expectedAggregateVersion: 0,
        releaseId: $firstReleaseId,
    ));

    expect(fn () => $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Into second release'),
        expectedAggregateVersion: 0,
        releaseId: $secondReleaseId,
    )))->toThrow(LogicException::class);
});

it('still records a normal local draft when no releaseId is given (regression)', function (): void {
    $bus = app(CommandBus::class);
    $slug = 'localdraft-'.uniqid();
    $documentId = (string) Str::uuid7();

    seedStagePage($documentId, $slug, 'Live');

    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: stagePagePayload($slug, 'Local edit'),
        expectedAggregateVersion: stagePageLiveVersion($documentId),
    ));

    $view = DocumentView::query()->findOrFail($documentId);

    expect($view->draft_payload['name'] ?? null)->toBe('Local edit')
        ->and($view->current_payload['name'] ?? null)->toBe('Live')
        ->and($view->release_payload)->toBeNull();
});
