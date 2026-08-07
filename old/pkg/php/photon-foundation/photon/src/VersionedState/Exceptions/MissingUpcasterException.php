<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use RuntimeException;

final class MissingUpcasterException extends RuntimeException
{
    public static function forHop(string $eventType, int $fromVersion, int $toVersion): self
    {
        return new self(sprintf(
            'No upcaster registered for event_type "%s" hop %d -> %d. Register an Upcaster keyed by (event_type, fromVersion=%d) before reading legacy events.',
            $eventType,
            $fromVersion,
            $fromVersion + 1,
            $fromVersion,
        ));
    }

    public static function downcastForbidden(string $eventType, int $storedVersion, int $currentVersion): self
    {
        return new self(sprintf(
            'Stored schema_version %d for event_type "%s" is greater than the current code-defined schema_version %d. Downcasting is not supported — refusing to read newer-than-code envelopes.',
            $storedVersion,
            $eventType,
            $currentVersion,
        ));
    }
}
