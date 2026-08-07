<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Events;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Releases\ReleasePublishManifest;

final class ReleasePublished extends Event
{
    public function __construct(
        public readonly ReleasePublishManifest $manifest = new ReleasePublishManifest,
        public readonly ?DateTimeImmutable $publishedAt = null,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}
