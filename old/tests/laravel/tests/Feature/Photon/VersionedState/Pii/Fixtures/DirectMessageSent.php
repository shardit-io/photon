<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Pii\Fixtures;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\HasPiiSubjects;

final class DirectMessageSent extends Event implements HasPiiSubjects
{
    /**
     * @param  array<string, string>  $subjects  property=>subject map carried alongside the event
     */
    public function __construct(
        public readonly string $messageId,
        public readonly EncryptedField $senderBody,
        public readonly EncryptedField $recipientCopy,
        public readonly array $subjects,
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
        return $this->subjects;
    }
}
