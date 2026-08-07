<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\Exceptions\PiiCiphertextCorruptedException;
use Init\Photon\VersionedState\Pii\Exceptions\PiiKeyDestroyedException;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Init\Photon\VersionedState\Serializer;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\DirectMessageSent;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\PlainEvent;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\ProfileRegistered;

function piiFreshId(): string
{
    return (string) Str::uuid7();
}

it('round-trips PII through the EventStore — create → store → load → decrypt', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = piiFreshId();

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('alice@example.com', $profileId),
            fullName: EncryptedField::of('Alice', $profileId),
            createdAtIso: '2026-05-03T00:00:00Z',
        ),
        'profile',
        $profileId,
        0,
    );

    $row = DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $profileId)
        ->first();
    $persisted = json_decode((string) $row->payload, true);
    expect($persisted['email'])->toHaveKey('ciphertext')
        ->and($persisted['email'])->not->toHaveKey('plaintext')
        ->and($persisted['fullName'])->toHaveKey('ciphertext');
    // Plaintext must NOT survive on disk.
    expect((string) $row->payload)->not->toContain('alice@example.com')
        ->and((string) $row->payload)->not->toContain('Alice');

    $loaded = iterator_to_array($store->loadStream('profile', $profileId));
    expect($loaded)->toHaveCount(1);
    /** @var ProfileRegistered $event */
    $event = $loaded[0];
    expect($event->email->reveal())->toBe('alice@example.com')
        ->and($event->fullName->reveal())->toBe('Alice')
        ->and($event->createdAtIso)->toBe('2026-05-03T00:00:00Z');
});

it('crypto-shreds — destroy-key makes decrypt fail and yields a tombstone field', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = piiFreshId();

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('bob@example.com', $profileId),
            fullName: EncryptedField::of('Bob', $profileId),
            createdAtIso: '2026-05-03T00:00:00Z',
        ),
        'profile',
        $profileId,
        0,
    );

    app(PiiKeyStore::class)->destroy($profileId);

    $loaded = iterator_to_array($store->loadStream('profile', $profileId));
    /** @var ProfileRegistered $event */
    $event = $loaded[0];

    expect($event->email->isShredded())->toBeTrue()
        ->and($event->fullName->isShredded())->toBeTrue()
        ->and($event->profileId)->toBe($profileId)
        ->and($event->createdAtIso)->toBe('2026-05-03T00:00:00Z');

    expect(fn () => $event->email->reveal())->toThrow(PiiKeyDestroyedException::class);

    // The event row is immutable — payload still on disk, only the key is gone.
    $row = DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $profileId)
        ->first();
    expect($row)->not->toBeNull();
});

it('routes per-property subjects independently — shredding one does not break the other', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $messageId = piiFreshId();

    $store->append(
        new DirectMessageSent(
            messageId: $messageId,
            senderBody: EncryptedField::of('hello world', 'user-1'),
            recipientCopy: EncryptedField::of('hi back', 'user-2'),
            subjects: ['senderBody' => 'user-1', 'recipientCopy' => 'user-2'],
        ),
        'dm',
        $messageId,
        0,
    );

    app(PiiKeyStore::class)->destroy('user-1');

    /** @var DirectMessageSent $event */
    $event = iterator_to_array($store->loadStream('dm', $messageId))[0];

    expect($event->senderBody->isShredded())->toBeTrue()
        ->and($event->recipientCopy->isShredded())->toBeFalse()
        ->and($event->recipientCopy->reveal())->toBe('hi back')
        ->and($event->messageId)->toBe($messageId);
});

it('detects ciphertext tampering via authenticated-encryption tag', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = piiFreshId();

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('eve@example.com', $profileId),
            fullName: EncryptedField::of('Eve', $profileId),
            createdAtIso: '2026-05-03T00:00:00Z',
        ),
        'profile',
        $profileId,
        0,
    );

    $row = DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $profileId)
        ->first();
    $payload = json_decode((string) $row->payload, true);
    // Decode → flip a byte in the middle → re-encode. Guarantees authentication-tag mismatch.
    $raw = base64_decode($payload['email']['ciphertext'], true);
    $mid = (int) floor(strlen($raw) / 2);
    $raw[$mid] = chr((ord($raw[$mid]) ^ 0xFF) & 0xFF);
    $payload['email']['ciphertext'] = base64_encode($raw);
    DB::table('photon_events')->where('event_id', $row->event_id)->update([
        'payload' => json_encode($payload),
    ]);

    expect(fn () => iterator_to_array($store->loadStream('profile', $profileId)))
        ->toThrow(PiiCiphertextCorruptedException::class);
});

it('events without HasPiiSubjects round-trip through the existing Serializer path with no envelope changes', function (): void {
    $serializer = app(Serializer::class);
    $event = new PlainEvent(aggregateId: 'a-1', note: 'hello');

    $envelope = $serializer->toArray($event);

    expect($envelope['payload'])->toBe(['aggregateId' => 'a-1', 'note' => 'hello']);

    $hydrated = $serializer->fromArray($envelope, PlainEvent::class);
    expect($hydrated)->toBeInstanceOf(PlainEvent::class)
        ->and($hydrated->aggregateId)->toBe('a-1')
        ->and($hydrated->note)->toBe('hello');
});

it('uses distinct nonces per encryption — same plaintext encrypts to different ciphertext', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $a = piiFreshId();
    $b = piiFreshId();

    foreach ([$a, $b] as $id) {
        $store->append(
            new ProfileRegistered(
                profileId: $id,
                email: EncryptedField::of('same@example.com', $id),
                fullName: EncryptedField::of('Same', $id),
                createdAtIso: '2026-05-03T00:00:00Z',
            ),
            'profile',
            $id,
            0,
        );
    }

    $rowA = json_decode((string) DB::table('photon_events')->where('aggregate_id', $a)->first()->payload, true);
    $rowB = json_decode((string) DB::table('photon_events')->where('aggregate_id', $b)->first()->payload, true);

    expect($rowA['email']['ciphertext'])->not->toBe($rowB['email']['ciphertext'])
        ->and($rowA['email']['nonce'])->not->toBe($rowB['email']['nonce']);
});
