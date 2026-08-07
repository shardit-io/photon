<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\TestCase;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;

/**
 * Pest base for projector tests. Behavior lives in
 * {@see InteractsWithProjection} so the same DSL is mixable into a project's
 * own Laravel-bootstrapped TestCase via Pest `uses()`.
 */
abstract class ProjectionTestCase extends TestCase
{
    use InteractsWithProjection;

    protected function tearDown(): void
    {
        $this->releaseProjectionScenarioClock();
        parent::tearDown();
    }
}
