<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Closure;
use PHPUnit\Framework\Assert;

/**
 * Fluent assertions returned by {@see Concerns\InteractsWithReplay::replay()}.
 *
 * Holds the forward-pass projection snapshot captured immediately before the
 * replay loop ran, the count of events fed through the projector, and the
 * caller-supplied closure that materializes a fresh read-model snapshot —
 * convergence assertions invoke it post-replay and compare against the
 * baseline.
 */
final class ReplayAssertions
{
    /**
     * @param  mixed  $forwardPassSnapshot  state captured before the replay began.
     * @param  Closure(): mixed  $captureState  re-invoked to materialize the post-replay snapshot.
     */
    public function __construct(
        private readonly mixed $forwardPassSnapshot,
        private readonly int $replayedEventCount,
        private readonly Closure $captureState,
    ) {}

    /**
     * Re-snapshot the read model after the replay and assert it matches the
     * forward-pass baseline — proving the projector is idempotent under a
     * historical re-run.
     */
    public function assertConvergesWithForwardPass(): self
    {
        $afterReplay = ($this->captureState)();

        Assert::assertEquals(
            $this->forwardPassSnapshot,
            $afterReplay,
            'Projection state diverged after replay — projector is not idempotent under historical re-run.',
        );

        return $this;
    }

    public function assertIdempotent(): self
    {
        return $this->assertConvergesWithForwardPass();
    }

    public function assertReplayedAtLeast(int $events): self
    {
        Assert::assertGreaterThanOrEqual(
            $events,
            $this->replayedEventCount,
            sprintf(
                'Expected replay to consume at least %d events, observed %d.',
                $events,
                $this->replayedEventCount,
            ),
        );

        return $this;
    }

    public function replayedEventCount(): int
    {
        return $this->replayedEventCount;
    }
}
