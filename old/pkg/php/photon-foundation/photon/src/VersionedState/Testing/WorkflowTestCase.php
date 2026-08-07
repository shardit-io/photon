<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Illuminate\Foundation\Testing\TestCase;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithWorkflow;

/**
 * Pest base for Temporal workflow tests.
 *
 * Composes {@see InteractsWithWorkflow} (WorkflowContext scoping, fake
 * CommandBus binding, replay-safety assertions) and tears the scenario down
 * in {@see tearDown()} so binding + clock state does not leak across tests.
 *
 * The Temporal SDK is NOT a hard dependency: tests that exercise
 * Photon-side mechanics work without it. Tests that need
 * Temporal\Testing\TestWorkflowEnvironment call {@see requiresTemporalTestEnvironment()}
 * — the trait skips the test when the SDK is absent.
 */
abstract class WorkflowTestCase extends TestCase
{
    use InteractsWithWorkflow;

    protected function tearDown(): void
    {
        $this->releaseWorkflowScenario();
        parent::tearDown();
    }
}
