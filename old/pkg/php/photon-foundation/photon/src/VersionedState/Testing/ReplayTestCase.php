<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\TestCase;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithReplay;

/**
 * Pest base for projector replay / idempotency tests. Composes
 * {@see InteractsWithReplay} (the replay loop wrapped in
 * {@see ReplayContext::replaying()}) and
 * {@see InteractsWithProjection} (forward-pass helpers + clock-aware
 * snapshot capture). Behavior lives in the traits so the same DSL is mixable
 * into a project's own Laravel-bootstrapped TestCase via Pest `uses()`.
 */
abstract class ReplayTestCase extends TestCase
{
    use InteractsWithProjection;
    use InteractsWithReplay;

    protected function tearDown(): void
    {
        $this->releaseProjectionScenarioClock();
        parent::tearDown();
    }
}
