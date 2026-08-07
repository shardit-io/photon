<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use Closure;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Testing\ReplayAssertions;

/**
 * DSL for replay tests — re-feeds every persisted event for an aggregate
 * through a projector inside a {@see ReplayContext::replaying()} scope and
 * returns a fluent {@see ReplayAssertions} to compare the post-replay
 * read-model state against the forward-pass baseline.
 *
 * The replay scope is the same singleton flag Projector::isReplaying() and
 * AssertNoSideEffectsDuringReplay observe — no parallel counter, no drift on
 * exception paths.
 */
trait InteractsWithReplay
{
    /**
     * Capture the forward-pass projection state, optionally truncate it via
     * $resetProjection (blue-green rebuild), then replay history through
     * $projector. The returned {@see ReplayAssertions} compares the captured
     * baseline against a fresh snapshot taken via $captureState.
     *
     * Omitting $resetProjection runs the replay on top of the live state —
     * a non-idempotent projector surfaces as a duplicate-key / overwrite
     * failure raised from inside this call.
     *
     * @param  Closure(): mixed  $captureState  materializes the comparable read-model snapshot;
     *                                          invoked once before replay and once after.
     * @param  Closure|null  $resetProjection  optional truncation hook run after the baseline
     *                                         snapshot but before the replay loop.
     */
    public function replay(
        string $aggregateType,
        string $aggregateId,
        Projector $projector,
        Closure $captureState,
        ?Closure $resetProjection = null,
    ): ReplayAssertions {
        $forwardPassSnapshot = $captureState();

        if ($resetProjection !== null) {
            $resetProjection();
        }

        $count = $this->runReplay($aggregateType, $aggregateId, $projector);

        return new ReplayAssertions($forwardPassSnapshot, $count, $captureState);
    }

    private function runReplay(
        string $aggregateType,
        string $aggregateId,
        Projector $projector,
    ): int {
        /** @var EventStore $store */
        $store = app(EventStore::class);

        /** @var ReplayContext $replay */
        $replay = app(ReplayContext::class);

        return $replay->replaying(function () use ($store, $projector, $aggregateType, $aggregateId): int {
            $count = 0;
            $iter = (function () use ($store, $aggregateType, $aggregateId, &$count) {
                foreach ($store->loadStream($aggregateType, $aggregateId) as $event) {
                    $count++;
                    yield $event;
                }
            })();

            $projector->project($iter);

            return $count;
        });
    }
}
