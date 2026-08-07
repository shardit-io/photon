<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\HasPiiSubjects;
use Init\Photon\VersionedState\Serializer;

uses(RefreshDatabase::class);

final class SerializerAuditExportFixtureEvent extends Event implements HasPiiSubjects
{
    /**
     * @param  array<string, mixed>  $channels
     */
    public function __construct(
        public readonly string $profileId,
        public readonly EncryptedField $email,
        public readonly ?EncryptedField $note,
        public readonly array $channels,
        public readonly DateTimeImmutable $occurredAt,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }

    public function getPiiSubjects(): array
    {
        return [
            'email' => 'profile-1',
            'note' => 'profile-1',
        ];
    }
}

it('normalizes audit-export payloads while masking and shredding encrypted fields', function (): void {
    $payload = app(Serializer::class)->toAuditExportPayload(
        new SerializerAuditExportFixtureEvent(
            profileId: 'profile-1',
            email: EncryptedField::of('ada@example.test', 'profile-1'),
            note: EncryptedField::shredded('profile-1'),
            channels: [
                'sms' => EncryptedField::of('+1-555-0100', 'profile-1'),
                'plain' => 'kept',
            ],
            occurredAt: new DateTimeImmutable('2026-05-15T10:11:12+06:00'),
        ),
    );

    expect($payload)->toMatchArray([
        'profileId' => 'profile-1',
        'email' => [
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'masked',
        ],
        'note' => [
            EncryptedField::ENVELOPE_MARKER => true,
            'state' => 'shredded',
        ],
        'channels' => [
            'sms' => [
                EncryptedField::ENVELOPE_MARKER => true,
                'state' => 'masked',
            ],
            'plain' => 'kept',
        ],
        'occurredAt' => '2026-05-15 04:11:12.000000',
    ]);
});
