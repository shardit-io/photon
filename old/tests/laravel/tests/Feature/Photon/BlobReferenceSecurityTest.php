<?php

use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Illuminate\Support\Facades\Config;

beforeEach(function () {
    Config::set('app.key', 'base64:QxZ9bTyNe6k90iHLrWCuWHa3gwxM/H2ymlk/wEYBLET=');
});

it('rejects staged reference with missing signature', function () {
    $payload = [
        'kind' => 'staged',
        'stagingKey' => 'staging/test.png',
        'originalFilename' => 'test.png',
        'contentType' => 'image/png',
        'sizeBytes' => 100,
        'checksum' => 'abc',
    ];

    expect(BlobReferenceCodec::tryDecode($payload))->toBeNull();
});

it('rejects staged reference with invalid signature', function () {
    $payload = [
        'kind' => 'staged',
        'stagingKey' => 'staging/test.png',
        'originalFilename' => 'test.png',
        'contentType' => 'image/png',
        'sizeBytes' => 100,
        'checksum' => 'abc',
        'signature' => 'invalid',
    ];

    expect(BlobReferenceCodec::tryDecode($payload))->toBeNull();
});

it('rejects staged reference with tampered metadata', function () {
    $reference = new StagedBlobReference(
        stagingKey: 'staging/test.png',
        originalFilename: 'test.png',
        contentType: 'image/png',
        sizeBytes: 100,
        checksum: 'abc',
    );

    $encoded = BlobReferenceCodec::encode($reference);
    $prefix = 'photon-blob:';
    $json = base64_decode(substr($encoded, strlen($prefix)));
    $payload = json_decode($json, true);

    // Tamper with sizeBytes
    $payload['sizeBytes'] = 999999;

    expect(BlobReferenceCodec::tryDecode($payload))->toBeNull();
});

it('rejects permanent reference with missing signature', function () {
    $payload = [
        'kind' => 'permanent',
        'key' => 'permanent/test.png',
        'originalFilename' => 'test.png',
        'contentType' => 'image/png',
        'sizeBytes' => 100,
        'checksum' => 'abc',
    ];

    // This used to pass before the fix (IDOR vulnerability)
    expect(BlobReferenceCodec::tryDecode($payload))->toBeNull();
});

it('accepts valid signed staged reference', function () {
    $reference = new StagedBlobReference(
        stagingKey: 'staging/test.png',
        originalFilename: 'test.png',
        contentType: 'image/png',
        sizeBytes: 100,
        checksum: 'abc',
    );

    $encoded = BlobReferenceCodec::encode($reference);
    $decoded = BlobReferenceCodec::decode($encoded);

    expect($decoded)->toBeInstanceOf(StagedBlobReference::class);
    expect($decoded->sizeBytes)->toBe(100);
});

it('accepts valid signed permanent reference', function () {
    $reference = new PermanentBlobReference(
        key: 'permanent/test.png',
        originalFilename: 'test.png',
        contentType: 'image/png',
        sizeBytes: 100,
        checksum: 'abc',
    );

    $encoded = BlobReferenceCodec::encode($reference);
    $decoded = BlobReferenceCodec::decode($encoded);

    expect($decoded)->toBeInstanceOf(PermanentBlobReference::class);
    expect($decoded->sizeBytes)->toBe(100);
});
