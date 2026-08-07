<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use DateTimeImmutable;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\Testing\TestClock;

/**
 * DSL for projector tests. Mix into any Laravel-bootstrapped test.
 *
 *     $this->project(new ProfileListProjector(), $stream->stream());
 */
trait InteractsWithProjection
{
    private ?TestClock $projectionScenarioClock = null;

    public function withProjectionClock(string|DateTimeImmutable $now): static
    {
        $this->projectionScenarioClock?->release();
        $this->projectionScenarioClock = TestClock::freeze($now);

        return $this;
    }

    /**
     * @param  HydratedStream|iterable<Event>  $events
     */
    public function project(Projector $projector, HydratedStream|iterable $events): void
    {
        $iterable = $events instanceof HydratedStream ? $events->events : $events;

        $projector->project($iterable);
    }

    protected function releaseProjectionScenarioClock(): void
    {
        $this->projectionScenarioClock?->release();
        $this->projectionScenarioClock = null;
    }
}
