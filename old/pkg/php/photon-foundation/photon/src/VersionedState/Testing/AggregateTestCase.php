<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\TestCase;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithAggregate;

/**
 * Pest base for "Given (events) / When (command) / Then (events)" aggregate
 * behavior tests over the real EventStore + CommandBus. Behavior lives in
 * {@see InteractsWithAggregate} so the same DSL is mixable into a project's
 * own Laravel-bootstrapped TestCase via Pest `uses()`.
 */
abstract class AggregateTestCase extends TestCase
{
    use InteractsWithAggregate;

    protected function tearDown(): void
    {
        $this->releaseAggregateScenarioClock();
        parent::tearDown();
    }
}
