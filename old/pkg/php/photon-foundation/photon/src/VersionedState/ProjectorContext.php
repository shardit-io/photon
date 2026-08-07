<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Closure;

/**
 * Process-scoped flag holder telling projection trait + replay helpers whether
 * a projector is currently applying events, and whether it is doing so as part
 * of a replay.
 *
 * Stack-counter semantics so nested project()/replaying() scopes (composed
 * projectors, idempotent replays inside live writes) stay consistent. Both
 * scopes release in finally — exception inside a handler still leaves the
 * counters at zero.
 *
 * Resolved as a Laravel singleton from RootServiceProvider so tests can grab
 * the same instance the EventStore + ReadOnlyProjection trait read from.
 */
final class ProjectorContext
{
    private int $applyingDepth = 0;

    private int $replayingDepth = 0;

    /** @var list<ProjectorDispatchContext> */
    private array $dispatchStack = [];

    public function isApplying(): bool
    {
        return $this->applyingDepth > 0;
    }

    public function isReplaying(): bool
    {
        return $this->replayingDepth > 0;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function applying(Closure $work): mixed
    {
        $this->applyingDepth++;

        try {
            return $work();
        } finally {
            $this->applyingDepth--;
        }
    }

    /**
     * Mark the surrounding $work as a replay AND open an applying scope so
     * projector handlers run with isApplying() === true throughout.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function replaying(Closure $work): mixed
    {
        $this->enterReplay();

        try {
            return $work();
        } finally {
            $this->exitReplay();
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function dispatching(ProjectorDispatchContext $context, Closure $work): mixed
    {
        $this->dispatchStack[] = $context;

        return $this->applying(function () use ($work): mixed {
            try {
                return $work();
            } finally {
                array_pop($this->dispatchStack);
            }
        });
    }

    public function currentDispatch(): ?ProjectorDispatchContext
    {
        return $this->dispatchStack === []
            ? null
            : $this->dispatchStack[array_key_last($this->dispatchStack)];
    }

    /**
     * Open a replay scope manually. Callers MUST pair with exitReplay() inside
     * a finally block. Bumps both counters so ReadOnlyProjection's
     * applyingDepth-based write guard stays in force during the scope.
     *
     * Used by the ReplayContext façade to expose a startReplay/stopReplay API
     * that integrators can wrap around external replay loops (e.g. Phase 11
     * blue-green rebuild) when a closure-shaped scope is awkward.
     */
    public function enterReplay(): void
    {
        $this->replayingDepth++;
        $this->applyingDepth++;
    }

    /**
     * Close a replay scope opened by enterReplay(). Throws on underflow so
     * paired-call bugs surface immediately rather than silently clamping the
     * counter and leaking the replaying flag.
     */
    public function exitReplay(): void
    {
        if ($this->replayingDepth <= 0) {
            throw new \LogicException(
                'ProjectorContext::exitReplay() called without a matching enterReplay() — '
                .'replay scopes must be paired in try/finally.'
            );
        }

        $this->applyingDepth--;
        $this->replayingDepth--;
    }
}
