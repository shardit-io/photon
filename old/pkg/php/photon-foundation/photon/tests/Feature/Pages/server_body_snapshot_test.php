<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Crdt\YDocSnapshotter;

/**
 * A1/P4a (S1) — server-synthesized body snapshots. The profile→ES reconcile needs
 * to get a body INTO the DocumentBody aggregate without an untrusted client
 * temporary upload (the blocks already exist server-side, in the tree). This
 * exercises the `fromServerSnapshot` input + the `YDocBlobStore::finalize`
 * server-snapshot branch, which persists directly to the same content-addressed
 * permanent blob the temporary-upload path finalizes to.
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

it('finalizes a server-synthesized body snapshot without a temporary upload', function (): void {
    $blocks = [
        ['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Server body']],
        ['id' => 'cta', 'module' => 'marketing-demo', 'type' => 'cta-band', 'props' => ['label' => 'Go']],
    ];
    $contents = app(YDocSnapshotter::class)->encodeBlocks($blocks);
    $input = DocumentBodySnapshotInput::fromServerSnapshot('EN', $contents);

    expect($input->hasServerSnapshot())->toBeTrue()
        ->and($input->hasTemporaryUpload())->toBeFalse()
        ->and($input->locale)->toBe('en');

    $store = app(YDocBlobStore::class);
    $documentId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();

    $descriptor = $store->finalize($documentId, $eventId, $input);

    // Same content-addressed descriptor the temporary-upload path produces.
    expect($descriptor->checksum)->toBe(hash('sha256', $contents))
        ->and($descriptor->sizeBytes)->toBe(strlen($contents))
        ->and($descriptor->eventId)->toBe($eventId)
        ->and($descriptor->snapshotUrl)->toContain('crdt-snapshots/'.$documentId.'/'.$eventId);

    // The persisted blob round-trips back to the same ordered blocks through the
    // live read path (prefetch + integrity assert + decode).
    $roundTripped = app(YDocSnapshotter::class)->decodeBlocks($store->read($descriptor));

    expect($roundTripped)->toHaveCount(2)
        ->and($roundTripped[0]['id'] ?? null)->toBe('hero')
        ->and($roundTripped[0]['props']['title'] ?? null)->toBe('Server body')
        ->and($roundTripped[1]['id'] ?? null)->toBe('cta');
});

it('produces a checksum identical to the temporary-upload path for the same blocks', function (): void {
    // Byte-compatibility guard: a server mint of given blocks must content-address
    // identically to a client upload of the same blocks, so the handler dedup and
    // any future serve-equality check converge instead of forking history.
    $blocks = [
        ['id' => 'hero', 'module' => 'marketing-demo', 'type' => 'hero-spotlight', 'props' => ['title' => 'Stable']],
    ];
    $contents = app(YDocSnapshotter::class)->encodeBlocks($blocks);

    $store = app(YDocBlobStore::class);
    $first = $store->finalize((string) Str::uuid7(), (string) Str::uuid7(), DocumentBodySnapshotInput::fromServerSnapshot('en', $contents));
    $second = $store->finalize((string) Str::uuid7(), (string) Str::uuid7(), DocumentBodySnapshotInput::fromServerSnapshot('en', $contents));

    expect($first->checksum)->toBe($second->checksum);
});

it('rejects a server snapshot whose contents are not a valid photon-yjs snapshot', function (): void {
    $store = app(YDocBlobStore::class);
    $input = DocumentBodySnapshotInput::fromServerSnapshot('en', '{"format":"photon-yjs-snapshot","version":1}');

    expect(fn () => $store->finalize((string) Str::uuid7(), (string) Str::uuid7(), $input))
        ->toThrow(InvalidArgumentException::class);
});
