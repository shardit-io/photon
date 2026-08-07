<?php

declare(strict_types=1);

namespace Init\Publication\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationTermMembershipReplaced extends Event
{
    /**
     * @param  list<string>  $categoryTermIds
     * @param  list<string>  $tagTermIds
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly string $entityCode,
        public readonly array $categoryTermIds,
        public readonly array $tagTermIds,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
