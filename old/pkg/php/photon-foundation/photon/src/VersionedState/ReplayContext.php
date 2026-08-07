<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Closure;

/**
 * Thin façade over ProjectorContext exposing the ADR-mandated replay-safety
 * surface: startReplay/stopReplay (manual API with mandatory try/finally
 * cleanup) and replaying(Closure) (convenience). Single-source-of-truth for
 * "are we replaying?" lives in the underlying ProjectorContext, so
 * ReadOnlyProjection's applyingDepth-based write guard, Projector::isReplaying(),
 * and AssertNoSideEffectsDuringReplay all read the same flag and cannot drift.
 *
 * Why a façade and not a duplicate counter:
 *   forward-consumer slices import this exact FQCN
 *   (Init\Photon\VersionedState\ReplayContext) for replay tooling, but a
 *   parallel counter would drift from ProjectorContext under exception paths.
 *   Delegating preserves the public ADR surface and keeps the invariant.
 *
 * Why EventStore::append is NOT wrapped in this slice:
 *   today EventStore::append uses ProjectorContext::applying() (live path),
 *   not replay; no projector-driven replay loop exists in EventStore (snapshot
 *   hydration rebuilds aggregate state without dispatching projectors). Phase
 *   11 (blue-green projection rebuild) is the integration point that will
 *   wrap its rebuild loop in startReplay/stopReplay via try/finally — see
 *   the comment near EventStore::loadStreamFromSnapshot.
 */
final class ReplayContext
{
    public function __construct(
        private readonly ProjectorContext $projectorContext,
    ) {}

    public function isReplaying(): bool
    {
        return $this->projectorContext->isReplaying();
    }

    /**
     * Open a replay scope. Caller MUST pair this with stopReplay() inside a
     * finally block — otherwise a projector exception leaves isReplaying()
     * stuck true for the rest of the request.
     */
    public function startReplay(): void
    {
        $this->projectorContext->enterReplay();
    }

    /**
     * Close a replay scope opened by startReplay(). Throws LogicException on
     * underflow so paired-call bugs surface immediately.
     */
    public function stopReplay(): void
    {
        $this->projectorContext->exitReplay();
    }

    /**
     * Convenience scope: open a replay, run $work, close it — exception-safe.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function replaying(Closure $work): mixed
    {
        return $this->projectorContext->replaying($work);
    }
}
