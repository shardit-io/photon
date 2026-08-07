<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use LogicException;

/**
 * Thrown by AssertNoSideEffectsDuringReplay::assert() when the assertion runs
 * while ReplayContext::isReplaying() is true. Extends LogicException so
 * callers can catch a domain-specific type while still benefiting from the
 * LogicException family (programmer error, not a runtime condition).
 */
final class SideEffectDuringReplayException extends LogicException
{
    public static function triggered(?string $message = null): self
    {
        return new self(
            'Side effect attempted during replay'
            .($message !== null ? ': '.$message : '')
            .'. Replay handlers must be pure with respect to external systems.'
        );
    }
}
