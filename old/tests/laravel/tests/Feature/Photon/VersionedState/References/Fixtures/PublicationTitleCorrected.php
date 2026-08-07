<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\References\Fixtures;

use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\EventMetadata;

final class PublicationTitleCorrected extends CorrectionEvent
{
    public function __construct(
        public readonly string $title,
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
