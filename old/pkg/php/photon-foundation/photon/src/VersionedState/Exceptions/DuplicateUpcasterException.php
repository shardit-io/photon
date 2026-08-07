<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use RuntimeException;

final class DuplicateUpcasterException extends RuntimeException
{
    public static function forSlot(string $eventType, int $fromVersion): self
    {
        return new self(sprintf(
            'Duplicate upcaster registration for event_type "%s" fromVersion=%d. Each (event_type, fromVersion) slot may have at most one Upcaster.',
            $eventType,
            $fromVersion,
        ));
    }
}
