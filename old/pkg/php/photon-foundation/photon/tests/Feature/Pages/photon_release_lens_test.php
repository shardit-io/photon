<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Http\Controllers\ResolvePhotonPageController;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\Workspace\PhotonWorkspace;

/**
 * A2 whole-site `?photonRelease=` preview lens (backend slice). The resolve overlays
 * a page's STAGED release metadata for an AUTHORIZED viewer, keeps the live body
 * (page bodies aren't release-staged yet), and — the critical safety property —
 * NEVER serves release content to an unauthorized viewer (leakage guard).
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'lens-9', 'label' => 'Lens'], JSON_THROW_ON_ERROR);
        }
    });
    config()->set('photon.manage_middleware', []);
});

function lensBindAuthorizer(bool $canManage): void
{
    app()->instance(PhotonAuthorizer::class, new class($canManage) implements PhotonAuthorizer
    {
        public function __construct(private bool $can) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return $this->can;
        }
    });
}

function lensSeedStagedPage(string $pageKey, string $releaseId, string $stagedName): string
{
    $bus = app(CommandBus::class);
    $documentId = (string) Str::uuid7();

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: $pageKey,
        documentPayload: ['id' => 'p', 'name' => 'Live', 'route' => '/p', 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));
    $v = DB::table(EventStore::TABLE)->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)->whereNull('release_id')
        ->orderByDesc('aggregate_version')->value('aggregate_version');
    $bus->dispatch(new PublishDocument($documentId, is_numeric($v) ? (int) $v : 0));
    app(EventStore::class)->append(Release::create('Lens release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'p', 'name' => $stagedName, 'route' => '/p', 'blocks' => []],
        expectedAggregateVersion: 0,
        releaseId: $releaseId,
    ));

    return $documentId;
}

function lensApply(string $pageKey, ?string $releaseId): array
{
    $controller = app(ResolvePhotonPageController::class);
    $method = (new ReflectionClass($controller))->getMethod('maybeApplyReleaseLens');
    $method->setAccessible(true);

    $resolved = [
        'page' => ['key' => $pageKey],
        'document' => PhotonDocumentData::createFromPayload([
            'id' => 'p', 'name' => 'Live', 'route' => '/p', 'updatedAt' => '2026-06-14T00:00:00.000Z',
            'blocks' => [['id' => 'hero', 'module' => 'demo', 'type' => 'hero', 'props' => ['x' => 1]]],
        ]),
    ];

    return $method->invoke(
        $controller,
        new Request,
        new PhotonWorkspace(profileId: null, branch: 'main'),
        $resolved,
        $releaseId,
        app(PhotonAuthorizer::class),
    );
}

it('overlays the staged release metadata for an authorized viewer, keeping the live body', function (): void {
    $pageKey = 'lens-'.uniqid();
    $releaseId = (string) Str::uuid7();
    lensSeedStagedPage($pageKey, $releaseId, 'Staged into release');
    lensBindAuthorizer(true);

    $doc = lensApply($pageKey, $releaseId)['document']->toArray();

    expect($doc['name'])->toBe('Staged into release')
        ->and($doc['blocks'])->toHaveCount(1)
        ->and($doc['blocks'][0]['id'])->toBe('hero');
});

it('NEVER overlays release content for an unauthorized viewer (leakage guard)', function (): void {
    $pageKey = 'lens-'.uniqid();
    $releaseId = (string) Str::uuid7();
    lensSeedStagedPage($pageKey, $releaseId, 'Staged into release');
    lensBindAuthorizer(false);

    expect(lensApply($pageKey, $releaseId)['document']->toArray()['name'])->toBe('Live');
});

it('falls back to live when the page is not staged in the requested release', function (): void {
    $pageKey = 'lens-'.uniqid();
    $releaseId = (string) Str::uuid7();
    lensSeedStagedPage($pageKey, $releaseId, 'Staged into release');
    lensBindAuthorizer(true);

    expect(lensApply($pageKey, (string) Str::uuid7())['document']->toArray()['name'])->toBe('Live');
});

it('serves live when no releaseId is supplied', function (): void {
    $pageKey = 'lens-'.uniqid();
    $releaseId = (string) Str::uuid7();
    lensSeedStagedPage($pageKey, $releaseId, 'Staged into release');
    lensBindAuthorizer(true);

    expect(lensApply($pageKey, null)['document']->toArray()['name'])->toBe('Live');
});
