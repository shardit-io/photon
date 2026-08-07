<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Pii\DatabaseKeyVaultDriver;
use Init\Photon\VersionedState\Pii\Exceptions\PiiKeyDestroyedException;
use Init\Photon\VersionedState\Pii\KeyVaultDriver;
use Init\Photon\VersionedState\Pii\PiiKeyStore;

it('binds DatabaseKeyVaultDriver as the default KeyVaultDriver', function (): void {
    $driver = app(KeyVaultDriver::class);

    expect($driver)->toBeInstanceOf(DatabaseKeyVaultDriver::class);
});

it('create() returns a 32-byte key and is idempotent for a never-destroyed subject', function (): void {
    $store = app(PiiKeyStore::class);

    $first = $store->create('subject-A');
    $second = $store->create('subject-A');
    $loaded = $store->get('subject-A');

    expect(strlen($first))->toBe(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)
        ->and($first)->toBe($second)
        ->and($first)->toBe($loaded);
});

it('getOrCreate() returns the existing key without rotating it', function (): void {
    $store = app(PiiKeyStore::class);

    $a1 = $store->create('subject-A');
    $a2 = $store->getOrCreate('subject-A');
    $b = $store->getOrCreate('subject-B');

    expect($a1)->toBe($a2)
        ->and($b)->not->toBe($a1)
        ->and(strlen($b))->toBe(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
});

it('destroy() crypto-shreds the subject — get() returns null and isDestroyed() is true', function (): void {
    $store = app(PiiKeyStore::class);
    $store->create('subject-X');

    $store->destroy('subject-X');

    expect($store->get('subject-X'))->toBeNull()
        ->and($store->isDestroyed('subject-X'))->toBeTrue();

    $row = DB::table('pii_keys')->where('subject', 'subject-X')->first();
    expect($row)->not->toBeNull()
        ->and($row->key_material)->toBeNull()
        ->and($row->destroyed_at)->not->toBeNull();
});

it('destroy() is irreversible — create() on a destroyed subject throws', function (): void {
    $store = app(PiiKeyStore::class);
    $store->create('subject-X');
    $store->destroy('subject-X');

    expect(fn () => $store->create('subject-X'))
        ->toThrow(PiiKeyDestroyedException::class);
});

it('destroy() is idempotent and works on a never-created subject', function (): void {
    $store = app(PiiKeyStore::class);

    $store->destroy('never-existed');
    $store->destroy('never-existed');

    expect($store->isDestroyed('never-existed'))->toBeTrue()
        ->and($store->get('never-existed'))->toBeNull();
});
