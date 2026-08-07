<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii\Events;

use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\EventMetadata;

final class PiiSubjectErased extends CorrectionEvent
{
    public function __construct(?string $eventId = null, ?EventMetadata $metadata = null)
    {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
