<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\ProfileRegistered;

/**
 * Foundation regression sub-suite — PII encryption round-trip.
 *
 * Composes EventStore + PiiKeyStore + EncryptedField end-to-end against
 * the real pgsql photon_events table to assert the encrypt → store →
 * load → decrypt path works as a single observable behavior. Companion
 * to PiiCryptoShreddingTest (key destruction / GDPR erasure) under the
 * same Foundation/ regression umbrella.
 */
function foundationPiiFreshId(): string
{
    return (string) Str::uuid7();
}

it('encrypts on append, persists ciphertext-only, and decrypts on loadStream', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var PiiKeyStore $keys */
    $keys = app(PiiKeyStore::class);

    $profileId = foundationPiiFreshId();
    $keys->getOrCreate($profileId);

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('alice@example.com', $profileId),
            fullName: EncryptedField::of('Alice Example', $profileId),
            createdAtIso: '2026-05-04T00:00:00Z',
        ),
        'profile',
        $profileId,
        0,
    );

    $row = DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $profileId)
        ->first();
    expect($row)->not->toBeNull();

    $rawPayload = (string) $row->payload;
    $persisted = json_decode($rawPayload, true);

    expect($persisted['email'])->toHaveKey('ciphertext')
        ->and($persisted['email'])->not->toHaveKey('plaintext')
        ->and($persisted['fullName'])->toHaveKey('ciphertext')
        ->and($persisted['fullName'])->not->toHaveKey('plaintext')
        ->and($rawPayload)->not->toContain('alice@example.com')
        ->and($rawPayload)->not->toContain('Alice Example');

    $loaded = iterator_to_array($store->loadStream('profile', $profileId));
    expect($loaded)->toHaveCount(1);

    /** @var ProfileRegistered $reloaded */
    $reloaded = $loaded[0];
    expect($reloaded)->toBeInstanceOf(ProfileRegistered::class)
        ->and($reloaded->profileId)->toBe($profileId)
        ->and($reloaded->email->reveal())->toBe('alice@example.com')
        ->and($reloaded->fullName->reveal())->toBe('Alice Example')
        ->and($reloaded->createdAtIso)->toBe('2026-05-04T00:00:00Z');
});

it('uses distinct nonces per encryption — the same plaintext yields different ciphertext per subject', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var PiiKeyStore $keys */
    $keys = app(PiiKeyStore::class);

    $profileA = foundationPiiFreshId();
    $profileB = foundationPiiFreshId();
    $keys->getOrCreate($profileA);
    $keys->getOrCreate($profileB);

    foreach ([$profileA, $profileB] as $id) {
        $store->append(
            new ProfileRegistered(
                profileId: $id,
                email: EncryptedField::of('shared@example.com', $id),
                fullName: EncryptedField::of('Shared Name', $id),
                createdAtIso: '2026-05-04T00:00:00Z',
            ),
            'profile',
            $id,
            0,
        );
    }

    $rowA = json_decode((string) DB::table('photon_events')->where('aggregate_id', $profileA)->first()->payload, true);
    $rowB = json_decode((string) DB::table('photon_events')->where('aggregate_id', $profileB)->first()->payload, true);

    expect($rowA['email']['ciphertext'])->not->toBe($rowB['email']['ciphertext'])
        ->and($rowA['email']['nonce'])->not->toBe($rowB['email']['nonce']);
});
