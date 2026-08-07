<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Init\Photon\VersionedState\Exceptions\SideEffectDuringReplayException;
use Init\Photon\VersionedState\ReplayContext;

/**
 * Drop this assertion at the top of any code path that performs an external
 * side effect (HTTP call, queued job dispatch, mailer send, file write, etc.)
 * to fail loudly when invoked during a historical replay.
 *
 * The intended use case is projector / saga handlers that branch on
 * isReplaying() — the assertion guarantees that a forgotten branch surfaces
 * as a SideEffectDuringReplayException rather than a silent duplicate side
 * effect during projection rebuild.
 */
final class AssertNoSideEffectsDuringReplay
{
    public static function assert(?string $message = null): void
    {
        if (app(ReplayContext::class)->isReplaying()) {
            throw SideEffectDuringReplayException::triggered($message);
        }
    }
}
