<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use RuntimeException;

final class SchemaVersionMismatchException extends RuntimeException
{
    public static function between(string $eventClass, int $expected, int $found): self
    {
        return new self(sprintf(
            'Event %s expects schema_version %d but envelope carries %d. '.
            'Register an upcaster (slice #7) to migrate older envelopes forward.',
            $eventClass,
            $expected,
            $found,
        ));
    }
}
