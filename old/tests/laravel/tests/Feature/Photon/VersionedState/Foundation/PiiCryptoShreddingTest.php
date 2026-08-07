<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\Exceptions\PiiKeyDestroyedException;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\DirectMessageSent;
use Tests\Feature\Photon\VersionedState\Pii\Fixtures\ProfileRegistered;

/**
 * Foundation regression sub-suite — crypto-shredding (GDPR erasure).
 *
 * After the PII key for a subject is destroyed, decryption MUST fail
 * with PiiKeyDestroyedException, EncryptedField MUST report
 * isShredded()===true, the underlying immutable event row MUST stay on
 * disk, and any non-PII payload field MUST stay readable. Per-property
 * subjects are erased independently — destroying one subject's key
 * does not affect another subject's field on the same event.
 */
function foundationShredFreshId(): string
{
    return (string) Str::uuid7();
}

it('makes decryption fail and marks the field shredded once the subject key is destroyed', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var PiiKeyStore $keys */
    $keys = app(PiiKeyStore::class);

    $profileId = foundationShredFreshId();
    $keys->getOrCreate($profileId);

    $store->append(
        new ProfileRegistered(
            profileId: $profileId,
            email: EncryptedField::of('bob@example.com', $profileId),
            fullName: EncryptedField::of('Bob Example', $profileId),
            createdAtIso: '2026-05-04T00:00:00Z',
        ),
        'profile',
        $profileId,
        0,
    );

    $keys->destroy($profileId);

    /** @var ProfileRegistered $reloaded */
    $reloaded = iterator_to_array($store->loadStream('profile', $profileId))[0];

    expect($reloaded->email->isShredded())->toBeTrue()
        ->and($reloaded->fullName->isShredded())->toBeTrue()
        ->and($reloaded->profileId)->toBe($profileId)
        ->and($reloaded->createdAtIso)->toBe('2026-05-04T00:00:00Z');

    expect(fn () => $reloaded->email->reveal())->toThrow(PiiKeyDestroyedException::class);
    expect(fn () => $reloaded->fullName->reveal())->toThrow(PiiKeyDestroyedException::class);

    $rowsAfter = DB::table('photon_events')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $profileId)
        ->count();
    expect($rowsAfter)->toBe(1);
});

it('shreds per-property subjects independently — destroying one key leaves another subject readable', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var PiiKeyStore $keys */
    $keys = app(PiiKeyStore::class);

    $messageId = foundationShredFreshId();
    $keys->getOrCreate('subject-sender');
    $keys->getOrCreate('subject-recipient');

    $store->append(
        new DirectMessageSent(
            messageId: $messageId,
            senderBody: EncryptedField::of('hello world', 'subject-sender'),
            recipientCopy: EncryptedField::of('hi back', 'subject-recipient'),
            subjects: ['senderBody' => 'subject-sender', 'recipientCopy' => 'subject-recipient'],
        ),
        'dm',
        $messageId,
        0,
    );

    $keys->destroy('subject-sender');

    /** @var DirectMessageSent $reloaded */
    $reloaded = iterator_to_array($store->loadStream('dm', $messageId))[0];

    expect($reloaded->senderBody->isShredded())->toBeTrue()
        ->and($reloaded->recipientCopy->isShredded())->toBeFalse()
        ->and($reloaded->recipientCopy->reveal())->toBe('hi back')
        ->and($reloaded->messageId)->toBe($messageId);
});
