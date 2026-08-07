<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Pii\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\HasPiiSubjects;

final class ProfileRegistered extends Event implements HasPiiSubjects
{
    public function __construct(
        public readonly string $profileId,
        public readonly EncryptedField $email,
        public readonly EncryptedField $fullName,
        public readonly string $createdAtIso,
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
        return ['email' => $this->profileId, 'fullName' => $this->profileId];
    }
}
