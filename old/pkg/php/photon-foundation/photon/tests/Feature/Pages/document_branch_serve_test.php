<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\Workspace\PhotonWorkspace;

/**
 * A1/P4-profile Slice 4 — per-branch SERVE switch. With `es_profile_branch_serve`
 * on, a profile-branch request whose branch row carries a PUBLISHED body is served
 * THAT branch's body (a per-branch DocumentBody resolved by aggregate id, off the
 * shadow's shared body_ref), so a branch publish changes what THAT branch serves
 * without affecting the default workspace or other branches. Else the tree body is
 * served unchanged (never blank, never another locale). Exercises
 * `maybeServeEsProfileBody` directly.
 */
beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return json_encode(['type' => 'TestActor', 'id' => 'branch-9', 'label' => 'Bo'], JSON_THROW_ON_ERROR);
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
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_draft_body', true);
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
function branchServeBlocks(string $title): array
{
    return [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];
}

function branchServeSnapshot(array $blocks): DocumentBodySnapshotInput
{
    return DocumentBodySnapshotInput::fromServerSnapshot('en', app(YDocSnapshotter::class)->encodeBlocks($blocks));
}

function branchServeVersion(string $documentId): int
{
    $v = DB::table(EventStore::TABLE)->where('aggregate_type', Document::TYPE)
        ->where('aggregate_id', $documentId)->whereNull('release_id')
        ->orderByDesc('aggregate_version')->value('aggregate_version');

    return is_numeric($v) ? max(0, (int) $v) : 0;
}

function branchServeTree(array $blocks): PhotonDocumentData
{
    return PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => $blocks]);
}

function branchServe(PhotonWorkspace $ws, string $key, PhotonDocumentData $treeDoc): PhotonDocumentData
{
    $mgr = app(PhotonPageManager::class);
    $method = (new ReflectionClass($mgr))->getMethod('maybeServeEsProfileBody');
    $method->setAccessible(true);

    return $method->invoke($mgr, $ws, $key, $treeDoc);
}

/**
 * Provision a profile shadow page + a PUBLISHED branch body on $branch.
 *
 * @param  array<int, array<string, mixed>>  $branchBlocks
 */
function branchServePublish(string $profileId, string $pageKey, array $branchBlocks, string $branch = 'main', bool $publish = true): string
{
    $bus = app(CommandBus::class);
    $documentId = ProfileShadowDocument::documentId($profileId, $pageKey);

    $bus->dispatch(new CreateDocument(
        documentId: $documentId,
        pageKey: ProfileShadowDocument::pageKey($profileId, $pageKey),
        documentPayload: ['id' => $pageKey, 'name' => 'Home', 'route' => '/', 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
        initialBodySnapshot: branchServeSnapshot(branchServeBlocks('Published shared body')),
    ));
    $bus->dispatch(new PublishDocument($documentId, branchServeVersion($documentId)));

    $scope = 'branch:'.$profileId.':'.$branch;
    $bus->dispatch(new SaveDocumentDraft(
        documentId: $documentId,
        documentPayload: ['id' => 'x', 'name' => 'WIP', 'route' => '/', 'blocks' => []],
        expectedAggregateVersion: branchServeVersion($documentId),
        scopeId: $scope,
        bodySnapshot: branchServeSnapshot($branchBlocks),
    ));

    if ($publish) {
        $bus->dispatch(new PublishDocument($documentId, branchServeVersion($documentId), scopeId: $scope));
    }

    return $documentId;
}

it('serves a branch published body for that branch, diverging from the tree', function (): void {
    Config::set('photon.es_profile_branch_serve', true);
    $profileId = (string) Str::uuid7();
    branchServePublish($profileId, 'home', branchServeBlocks('Branch published body'));

    $served = branchServe(
        new PhotonWorkspace(profileId: $profileId, branch: 'main'),
        'home',
        branchServeTree(branchServeBlocks('Tree body')),
    );

    expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Branch published body');
});

it('falls back to the tree when es_profile_branch_serve is off', function (): void {
    Config::set('photon.es_profile_branch_serve', false);
    $profileId = (string) Str::uuid7();
    branchServePublish($profileId, 'home', branchServeBlocks('Branch published body'));

    $tree = branchServeTree(branchServeBlocks('Tree body'));
    $served = branchServe(new PhotonWorkspace(profileId: $profileId, branch: 'main'), 'home', $tree);

    // Flag off → the branch body is never preferred (the shadow/tree gate decides;
    // here the tree diverges from the shared shadow so the tree is served).
    expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree body');
});

it('does not serve one branch body to another branch (scope isolation)', function (): void {
    Config::set('photon.es_profile_branch_serve', true);
    $profileId = (string) Str::uuid7();
    branchServePublish($profileId, 'home', branchServeBlocks('Main branch body'), 'main');

    // A request on a DIFFERENT branch with no published row → the tree, never main's body.
    $served = branchServe(
        new PhotonWorkspace(profileId: $profileId, branch: 'feature'),
        'home',
        branchServeTree(branchServeBlocks('Tree body')),
    );

    expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree body');
});

it('falls back to the tree when the branch has a draft body but no PUBLISHED body', function (): void {
    Config::set('photon.es_profile_branch_serve', true);
    $profileId = (string) Str::uuid7();
    // publish=false → a branch draft body exists but was never promoted to published.
    branchServePublish($profileId, 'home', branchServeBlocks('Unpublished branch body'), 'main', publish: false);

    $served = branchServe(
        new PhotonWorkspace(profileId: $profileId, branch: 'main'),
        'home',
        branchServeTree(branchServeBlocks('Tree body')),
    );

    expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree body');
});

it('serves the tree (never blank) when the published branch body has no snapshot for the current locale', function (): void {
    Config::set('photon.es_profile_branch_serve', true);
    $profileId = (string) Str::uuid7();
    branchServePublish($profileId, 'home', branchServeBlocks('Branch published body'));

    // app()->setLocale to a locale the branch body has no snapshot for → exact-locale
    // guard misses → tree fallback (never another locale, never blank).
    app()->setLocale('zz');
    $served = branchServe(
        new PhotonWorkspace(profileId: $profileId, branch: 'main'),
        'home',
        branchServeTree(branchServeBlocks('Tree body')),
    );

    expect($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree body');
});
