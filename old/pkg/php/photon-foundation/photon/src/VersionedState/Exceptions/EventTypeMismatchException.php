<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use RuntimeException;

final class EventTypeMismatchException extends RuntimeException
{
    public static function between(string $expected, string $found): self
    {
        return new self(sprintf(
            'Envelope event_type "%s" does not match requested event class "%s".',
            $found,
            $expected,
        ));
    }
}
