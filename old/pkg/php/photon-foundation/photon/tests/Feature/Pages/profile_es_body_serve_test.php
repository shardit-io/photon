<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\Workspace\PhotonWorkspace;

/**
 * A1/P4b — guarded ES body SERVE switch. With `es_profile_body` on, resolve serves
 * a profile page's body from the event-sourced shadow DocumentBody, but ONLY when
 * it is present AND byte-equal to the tree body; otherwise the tree (source of
 * truth) is served unchanged. Exercises `maybeServeEsProfileBody` directly.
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

/** @return array<int, array<string, mixed>> */
function p4bBlocks(string $title = 'Served from ES'): array
{
    return [['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => $title]]];
}

/** @param array<int, array<string, mixed>> $blocks */
function p4bProvisionShadow(string $profileId, string $pageKey, array $blocks): void
{
    $input = $blocks === []
        ? null
        : DocumentBodySnapshotInput::fromServerSnapshot('en', app(YDocSnapshotter::class)->encodeBlocks($blocks));

    app(CommandBus::class)->dispatch(new CreateDocument(
        documentId: ProfileShadowDocument::documentId($profileId, $pageKey),
        pageKey: ProfileShadowDocument::pageKey($profileId, $pageKey),
        documentPayload: ['id' => $pageKey, 'name' => 'Home', 'route' => '/', 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
        initialBodySnapshot: $input,
    ));
}

/** @param array<int, array<string, mixed>> $blocks */
function p4bTreeDoc(array $blocks): PhotonDocumentData
{
    return PhotonDocumentData::createFromPayload(['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => $blocks]);
}

function p4bServe(PhotonWorkspace $ws, string $key, PhotonDocumentData $treeDoc): PhotonDocumentData
{
    $mgr = app(PhotonPageManager::class);
    $method = (new ReflectionClass($mgr))->getMethod('maybeServeEsProfileBody');
    $method->setAccessible(true);

    return $method->invoke($mgr, $ws, $key, $treeDoc);
}

it('serves the ES shadow body when present and equal to the tree body', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    p4bProvisionShadow('p', 'home', p4bBlocks());

    $tree = p4bTreeDoc(p4bBlocks());
    $served = p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree);

    // A NEW document (materialized through the ES body path) with identical output.
    expect($served)->not->toBe($tree)
        ->and($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Served from ES')
        ->and($served->toArray()['blocks'])->toEqual($tree->toArray()['blocks']);
});

it('falls back to the tree body when es_profile_body is off', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', false);
    p4bProvisionShadow('p', 'home', p4bBlocks());

    $tree = p4bTreeDoc(p4bBlocks());
    $served = p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree);

    expect($served)->toBe($tree); // untouched instance
});

it('falls back to the tree body when the shadow body is empty', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    p4bProvisionShadow('p', 'home', []); // shadow exists, body empty

    $tree = p4bTreeDoc(p4bBlocks());
    expect(p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree))->toBe($tree);
});

it('falls back to the tree body when the shadow body diverges from the tree', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    p4bProvisionShadow('p', 'home', p4bBlocks('ES content'));

    $tree = p4bTreeDoc(p4bBlocks('Tree wins'));
    $served = p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree);

    // Divergence => tree is the source of truth.
    expect($served)->toBe($tree)
        ->and($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree wins');
});

it('falls back to the tree body when no shadow exists', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);

    $tree = p4bTreeDoc(p4bBlocks());
    expect(p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree))->toBe($tree);
});

it('never serves ES for the default workspace (no profileId)', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    p4bProvisionShadow('p', 'home', p4bBlocks());

    $tree = p4bTreeDoc(p4bBlocks());
    // profileId null => self-guard returns the tree untouched.
    expect(p4bServe(new PhotonWorkspace(profileId: null, branch: 'main'), 'home', $tree))->toBe($tree);
});

/*
 * P3c (drop) — a stripped/ref-only tree node (empty embedded blocks) is served
 * authoritatively from the shadow body when `es_profile_tree_refs_only` is on, so
 * a dropped page renders instead of going blank. Flag-gated and scoped to
 * empty-tree nodes; a still-embedded page keeps the byte-equality transition.
 */
it('serves the ES body for a stripped/ref-only node when the drop flag is on', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_profile_tree_refs_only', true);
    p4bProvisionShadow('p', 'home', p4bBlocks());

    // The tree node has been stripped: no embedded blocks. The shadow body alone
    // carries the content — and the equality gate has nothing to compare against.
    $tree = p4bTreeDoc([]);
    $served = p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree);

    expect($served)->not->toBe($tree)
        ->and($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Served from ES');
});

it('serves an empty stripped node UNCHANGED when the drop flag is off', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_profile_tree_refs_only', false);
    p4bProvisionShadow('p', 'home', p4bBlocks());

    // Without the drop flag, an empty tree node is NOT a stripped node: the
    // byte-equality gate (ES non-empty vs tree empty) fails => tree wins (empty),
    // so the authoritative serve cannot leak in before the flag is flipped.
    $tree = p4bTreeDoc([]);
    expect(p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree))->toBe($tree);
});

it('keeps the embedded-page byte-equality gate when the drop flag is on', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_profile_tree_refs_only', true);
    p4bProvisionShadow('p', 'home', p4bBlocks('ES content'));

    // The page still embeds blocks (not stripped) => the drop branch does NOT apply
    // and the divergent ES body is rejected in favour of the embedded tree body.
    $tree = p4bTreeDoc(p4bBlocks('Tree wins'));
    $served = p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree);

    expect($served)->toBe($tree)
        ->and($served->toArray()['blocks'][0]['props']['title'] ?? null)->toBe('Tree wins');
});

it('serves a stripped node UNCHANGED (empty) when the shadow body is also empty', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_profile_tree_refs_only', true);
    p4bProvisionShadow('p', 'home', []); // shadow exists but carries no body

    // Drop mode never fabricates content: an empty shadow body falls back to the
    // (empty) tree rather than inventing blocks.
    $tree = p4bTreeDoc([]);
    expect(p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree))->toBe($tree);
});

it('does NOT serve another locale for a stripped node missing the requested locale', function (): void {
    Config::set('photon.es_profile_pages', true);
    Config::set('photon.es_profile_body', true);
    Config::set('photon.es_profile_tree_refs_only', true);
    p4bProvisionShadow('p', 'home', p4bBlocks()); // shadow holds ONLY the 'en' snapshot

    // Request the page in 'fr'. assemble() would fall back to the 'en' snapshot, but
    // drop mode must require the EXACT locale snapshot — otherwise it serves 'en'
    // content for an 'fr' request. With no 'fr' snapshot it falls back to the tree.
    Config::set('app.locale', 'fr');
    $tree = p4bTreeDoc([]);
    expect(p4bServe(new PhotonWorkspace(profileId: 'p', branch: 'main'), 'home', $tree))->toBe($tree);
});
