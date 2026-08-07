<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Testing;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Exceptions\SideEffectDuringReplayException;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithWorkflow;
use Init\Photon\VersionedState\Testing\WorkflowTestCase;
use RuntimeException;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\DispatchingWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\HelloWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\ReplaySensitiveWorkflow;
use Tests\Feature\Photon\VersionedState\Testing\Fixtures\ThrowingWorkflow;
use Tests\TestCase;

final class FakeWorkflowCommand extends Command {}

/**
 * Self-test for {@see WorkflowTestCase}: exercises the SDK-independent
 * surface (WorkflowContext scoping, FakeCommandBus capture via
 * PhotonActivity dispatcher seam, ReplayContext-driven replay-safety
 * assertion, ambient stack cleanup on workflow exception). Tests requiring
 * Temporal\Testing\TestWorkflowEnvironment skip via
 * requiresTemporalTestEnvironment().
 */
final class WorkflowTestCaseTest extends TestCase
{
    use InteractsWithWorkflow;

    protected function tearDown(): void
    {
        $this->releaseWorkflowScenario();
        parent::tearDown();
    }

    public function test_workflow_runs_under_workflow_context_scope(): void
    {
        $ctx = new WorkflowContext('corr-1', 'cmd-1');
        $run = $this->withWorkflowContext($ctx)->runWorkflow(
            HelloWorkflow::class,
            entrypoint: fn (HelloWorkflow $w) => $w->run('world'),
        );

        $this->assertSame('hello world', $run->returnValue());
        $this->assertSame($ctx, $run->workflowContext());
        $this->assertNull(
            WorkflowContext::current(),
            'Ambient WorkflowContext must be released after runWorkflow() completes.',
        );
    }

    public function test_fake_command_bus_captures_activity_dispatch(): void
    {
        $bus = $this->bindFakeCommandBus();
        $command = new FakeWorkflowCommand;

        $run = $this->withWorkflowContext(new WorkflowContext('corr-2', 'cmd-2'))
            ->runWorkflow(
                DispatchingWorkflow::class,
                entrypoint: fn (DispatchingWorkflow $w) => $w->run($command),
            );

        $this->assertSame('dispatched', $run->returnValue());
        $this->assertSame([$command], $bus->dispatched());
        $this->assertSame([$command], $run->dispatchedCommands());
    }

    public function test_workflow_context_released_even_when_workflow_throws(): void
    {
        $caught = null;
        try {
            $this->runWorkflow(
                ThrowingWorkflow::class,
                entrypoint: fn (ThrowingWorkflow $w) => $w->run(),
            );
        } catch (RuntimeException $e) {
            $caught = $e;
        }

        $this->assertNotNull($caught, 'Expected workflow body exception to bubble out of runWorkflow().');
        $this->assertNull(
            WorkflowContext::current(),
            'WorkflowContext stack must unwind in the scope() finally block on workflow exception.',
        );
    }

    public function test_assert_no_side_effects_during_replay_surfaces_violation(): void
    {
        $run = $this->runWorkflow(
            ReplaySensitiveWorkflow::class,
            entrypoint: fn (ReplaySensitiveWorkflow $w) => $w->run(),
        );

        $this->assertSame('live', $run->returnValue());

        $this->expectException(SideEffectDuringReplayException::class);

        $this->assertNoSideEffectsDuringReplay($run);
    }

    public function test_requires_temporal_test_environment_marks_skipped_when_sdk_absent(): void
    {
        if (class_exists('Temporal\Testing\TestWorkflowEnvironment')) {
            $this->markTestSkipped('Temporal SDK is installed — this self-test only asserts the absent-SDK skip path.');
        }

        $caught = null;
        try {
            self::requiresTemporalTestEnvironment();
        } catch (\PHPUnit\Framework\SkippedWithMessageException $e) {
            $caught = $e;
        }

        $this->assertNotNull(
            $caught,
            'requiresTemporalTestEnvironment() must throw SkippedWithMessageException when the Temporal SDK is unavailable.',
        );
        $this->assertStringContainsString('Temporal PHP SDK testing environment is not installed', $caught->getMessage());
    }

    public function test_workflow_test_case_symbol_exists(): void
    {
        $this->assertTrue(
            class_exists(WorkflowTestCase::class),
            'Init\\Photon\\VersionedState\\Testing\\WorkflowTestCase must be present in the foundation pkg.',
        );
    }
}
