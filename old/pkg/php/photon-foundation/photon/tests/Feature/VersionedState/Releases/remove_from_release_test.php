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
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease;
use Init\Photon\VersionedState\Releases\Commands\RemoveAggregateFromRelease;
use Init\Photon\VersionedState\Releases\Events\AggregateRemovedFromRelease;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleasePublisher;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A2 remove-from-release — Slice 1: the removal TOMBSTONE event +
 * ReleasePublisher::touchedAggregates exclusion. An aggregate whose latest
 * release-scoped event is an AggregateRemovedFromRelease must not publish, and
 * re-staging it after removal must re-include it (the new staged event out-orders
 * the tombstone by append_order).
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'rm-9', 'label' => 'Rem'], JSON_THROW_ON_ERROR);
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

function rmLiveVersion(string $documentId): int
{
    $v = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Document::TYPE)->where('aggregate_id', $documentId)
        ->whereNull('release_id')->orderByDesc('aggregate_version')->value('aggregate_version');

    return is_numeric($v) ? max(0, (int) $v) : 0;
}

function rmReleaseVersion(string $releaseId, string $documentId): int
{
    return (int) (DB::table('release_aggregate_versions')
        ->where('release_id', $releaseId)
        ->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)
        ->value('version') ?? 0);
}

function rmSeedAndStage(string $documentId, string $releaseId, string $slug): void
{
    $bus = app(CommandBus::class);

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: 'page:'.$slug,
        documentPayload: ['id' => 'p-'.$slug, 'name' => 'Live', 'route' => '/'.$slug, 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($documentId, rmLiveVersion($documentId)));
    app(EventStore::class)->append(Release::create('Compose'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'p-'.$slug, 'name' => 'Staged', 'route' => '/'.$slug, 'blocks' => []],
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));
}

function rmTombstone(string $documentId, string $releaseId): void
{
    app(EventStore::class)->append(
        new AggregateRemovedFromRelease(Document::TYPE, $documentId, $releaseId),
        Document::TYPE,
        $documentId,
        rmReleaseVersion($releaseId, $documentId),
        new AppendContext(releaseId: $releaseId),
    );
}

/** @return list<string> the Document aggregate ids the publisher considers "touched" */
function rmTouchedDocIds(string $releaseId): array
{
    $publisher = app(ReleasePublisher::class);
    $method = (new ReflectionClass($publisher))->getMethod('touchedAggregates');
    $method->setAccessible(true);
    $touched = $method->invoke($publisher, $releaseId);

    return array_values(array_map(
        static fn ($a): string => $a->aggregateId,
        array_filter($touched, static fn ($a): bool => $a->aggregateType === Document::TYPE),
    ));
}

it('touches a staged aggregate, then excludes it once a removal tombstone is its latest release event', function (): void {
    $slug = 'rm-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    rmSeedAndStage($documentId, $releaseId, $slug);
    expect(rmTouchedDocIds($releaseId))->toContain($documentId);

    rmTombstone($documentId, $releaseId);
    expect(rmTouchedDocIds($releaseId))->not->toContain($documentId);
});

it('re-includes the aggregate when it is staged again after removal (re-add out-orders the tombstone)', function (): void {
    $slug = 'readd-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    rmSeedAndStage($documentId, $releaseId, $slug);
    rmTombstone($documentId, $releaseId);
    expect(rmTouchedDocIds($releaseId))->not->toContain($documentId);

    app(CommandBus::class)->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 're', 'name' => 'Re-staged', 'route' => '/'.$slug, 'blocks' => []],
        expectedAggregateVersion: rmReleaseVersion($releaseId, $documentId),
        releaseId: $releaseId,
    ));

    expect(rmTouchedDocIds($releaseId))->toContain($documentId);
});

it('leaves a different staged aggregate touched when only one is removed', function (): void {
    $releaseId = (string) Str::uuid7();
    $keptId = (string) Str::uuid7();
    $removedId = (string) Str::uuid7();

    rmSeedAndStage($keptId, $releaseId, 'kept-'.uniqid());
    // Stage a second doc into the SAME release (release already exists).
    $bus = app(CommandBus::class);
    $bus->dispatch(new CreateDocument(
        documentId: $removedId, pageKey: 'page:rmv-'.uniqid(),
        documentPayload: ['id' => 'rmv', 'name' => 'Live', 'route' => '/rmv', 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(), bodyReferenceId: (string) Str::uuid7(),
    ));
    $bus->dispatch(new PublishDocument($removedId, rmLiveVersion($removedId)));
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $removedId, documentPayload: ['id' => 'rmv', 'name' => 'Staged', 'route' => '/rmv', 'blocks' => []],
        expectedAggregateVersion: 0, releaseId: $releaseId,
    ));

    expect(rmTouchedDocIds($releaseId))->toContain($keptId)->toContain($removedId);

    rmTombstone($removedId, $releaseId);

    $touched = rmTouchedDocIds($releaseId);
    expect($touched)->toContain($keptId)->not->toContain($removedId);
});

it('clears the preview projection and contents row on removal, keeping the version counter', function (): void {
    $slug = 'proj-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    rmSeedAndStage($documentId, $releaseId, $slug);

    // Staged: a contents row + a cached preview on the view.
    expect(DB::table('release_contents')->where('release_id', $releaseId)->where('aggregate_id', $documentId)->count())->toBe(1)
        ->and(DocumentView::query()->find($documentId)?->release_payload['release_id'] ?? null)->toBe($releaseId);

    rmTombstone($documentId, $releaseId);

    expect(DB::table('release_contents')->where('release_id', $releaseId)->where('aggregate_id', $documentId)->count())->toBe(0)
        ->and(DocumentView::query()->find($documentId)?->release_payload)->toBeNull()
        // The release-scoped version counter is KEPT so a re-add appends past the tombstone.
        ->and(DB::table('release_aggregate_versions')->where('release_id', $releaseId)->where('aggregate_id', $documentId)->count())->toBe(1);
});

// NOTE: the driver's surviving-release re-point branch (cleanup re-pointing the
// preview to another release that also stages the aggregate) is defensive and
// unreachable in normal flow — SaveDocumentDraftHandler::stageIntoRelease enforces
// "one active release preview per aggregate", so an aggregate is never staged into
// two releases at once. Not tested (cannot construct the precondition).

// ---- Slice 3: the RemoveAggregateFromRelease command + handler (HTTP path drives this) ----

function rmDispatch(string $releaseId, string $documentId): void
{
    app(CommandBus::class)->dispatch(new RemoveAggregateFromRelease(
        releaseId: $releaseId,
        targetAggregateType: Document::TYPE,
        targetAggregateId: $documentId,
    ));
}

function rmReleaseAggregateVersion(string $releaseId): int
{
    $v = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Release::TYPE)->where('aggregate_id', $releaseId)
        ->whereNull('release_id')->orderByDesc('aggregate_version')->value('aggregate_version');

    return is_numeric($v) ? max(0, (int) $v) : 0;
}

it('removes via the command handler: excludes from publish + clears the contents row', function (): void {
    $slug = 'cmd-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    rmSeedAndStage($documentId, $releaseId, $slug);
    expect(rmTouchedDocIds($releaseId))->toContain($documentId);

    rmDispatch($releaseId, $documentId);

    expect(rmTouchedDocIds($releaseId))->not->toContain($documentId)
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->where('aggregate_id', $documentId)->count())->toBe(0);
});

it('404s the command when the aggregate is not staged (idempotent double-remove)', function (): void {
    $slug = 'idem-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    rmSeedAndStage($documentId, $releaseId, $slug);

    rmDispatch($releaseId, $documentId); // first remove succeeds

    // Second remove — the contents row is gone, so it 404s rather than appending a
    // redundant tombstone.
    expect(fn () => rmDispatch($releaseId, $documentId))->toThrow(HttpException::class);
});

it('409s the command on a published/cancelled release', function (): void {
    $slug = 'closed-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    rmSeedAndStage($documentId, $releaseId, $slug);

    app(CommandBus::class)->dispatch(new CancelRelease(
        aggregateId: $releaseId,
        expectedAggregateVersion: rmReleaseAggregateVersion($releaseId),
    ));

    expect(fn () => rmDispatch($releaseId, $documentId))->toThrow(HttpException::class);
});

it('404s the command for an unknown release', function (): void {
    expect(fn () => rmDispatch((string) Str::uuid7(), (string) Str::uuid7()))->toThrow(HttpException::class);
});

// ---- Slice 3 (HTTP): the DELETE contents ROUTE end-to-end through the controller ----
// Sibling release routes are HTTP-tested in studio_http_endpoints_test.php; the command
// tests above drive the bus directly. These cover the new removal route's wiring
// (route → ManageVersionedStateReleaseController::removeContent → command → handler →
// projector) and the rendered success/404 responses, which nothing else exercises.

it('removes a staged aggregate through the DELETE contents endpoint (HTTP)', function (): void {
    $slug = 'http-'.uniqid();
    $documentId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();
    rmSeedAndStage($documentId, $releaseId, $slug);
    expect(rmTouchedDocIds($releaseId))->toContain($documentId);

    $this->deleteJson(
        '/api/photon/v1/versioned-state/releases/'.$releaseId.'/contents/'.Document::TYPE.'/'.$documentId
    )->assertOk()->assertJsonPath('ok', true)->assertJsonPath('aggregateId', $releaseId);

    expect(rmTouchedDocIds($releaseId))->not->toContain($documentId)
        ->and(DB::table('release_contents')->where('release_id', $releaseId)->where('aggregate_id', $documentId)->count())->toBe(0);
});

it('404s the DELETE contents endpoint when the aggregate is not staged (HTTP)', function (): void {
    $releaseId = (string) Str::uuid7();
    app(EventStore::class)->append(Release::create('Empty release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    $this->deleteJson(
        '/api/photon/v1/versioned-state/releases/'.$releaseId.'/contents/'.Document::TYPE.'/'.((string) Str::uuid7())
    )->assertNotFound();
});
