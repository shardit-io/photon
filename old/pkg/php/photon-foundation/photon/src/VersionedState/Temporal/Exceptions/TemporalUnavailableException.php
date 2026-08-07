<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when WorkflowClient cannot reach the Temporal frontend — used by
 * healthcheck() / start() when the bounded reconnect attempts are exhausted.
 */
final class TemporalUnavailableException extends RuntimeException
{
    public static function afterAttempts(int $attempts, ?Throwable $previous = null): self
    {
        return new self(
            sprintf('Temporal frontend unreachable after %d reconnect attempt(s).', $attempts),
            0,
            $previous,
        );
    }
}
