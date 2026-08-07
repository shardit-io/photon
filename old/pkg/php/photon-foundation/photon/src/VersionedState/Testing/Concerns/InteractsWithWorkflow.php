<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Init\Photon\VersionedState\Exceptions\SideEffectDuringReplayException;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Testing\FakeCommandBus;
use Init\Photon\VersionedState\Testing\TestClock;
use Init\Photon\VersionedState\Testing\WorkflowRunResult;
use PHPUnit\Framework\Assert;

/**
 * DSL for workflow tests: WorkflowContext scoping, fake CommandBus binding,
 * Temporal SDK availability gate, and replay-safety assertions.
 *
 * The trait does NOT depend on the Temporal PHP SDK at compile time —
 * {@see requiresTemporalTestEnvironment()} is the single skip-gate that
 * consumers call from setUp() (or per-test) when they need
 * Temporal\Testing\TestWorkflowEnvironment. Tests that exercise Photon-side
 * mechanics only (WorkflowContext propagation, FakeCommandBus capture,
 * ReplayContext::replaying() re-execution) work without the SDK installed.
 */
trait InteractsWithWorkflow
{
    private ?WorkflowContext $workflowScenarioContext = null;

    private ?FakeCommandBus $workflowScenarioBus = null;

    private bool $workflowScenarioBusBound = false;

    private ?TestClock $workflowScenarioClock = null;

    /**
     * Skip the current test cleanly when Temporal\Testing\TestWorkflowEnvironment
     * is not autoloadable. Single source of truth for SDK availability so
     * consumer tests don't repeat class_exists()/markTestSkipped() boilerplate.
     */
    protected static function requiresTemporalTestEnvironment(): void
    {
        if (! class_exists('Temporal\Testing\TestWorkflowEnvironment')) {
            Assert::markTestSkipped('Temporal PHP SDK testing environment is not installed (composer require --dev temporal/sdk).');
        }
    }

    public function withWorkflowContext(?WorkflowContext $context = null): self
    {
        $this->workflowScenarioContext = $context ?? new WorkflowContext(
            correlationId: 'corr-'.bin2hex(random_bytes(4)),
            commandId: 'cmd-'.bin2hex(random_bytes(4)),
        );

        return $this;
    }

    /**
     * Install $bus (or a fresh one) under PhotonActivity::CONTAINER_DISPATCHER_KEY
     * so any PhotonActivity::dispatch() running inside runWorkflow() captures
     * its command into the recorder.
     */
    public function bindFakeCommandBus(?FakeCommandBus $bus = null): FakeCommandBus
    {
        $this->workflowScenarioBus = $bus ?? new FakeCommandBus;

        $dispatcher = $this->workflowScenarioBus->asDispatcher();
        app()->instance(PhotonActivity::CONTAINER_DISPATCHER_KEY, $dispatcher);

        $this->workflowScenarioBusBound = true;

        return $this->workflowScenarioBus;
    }

    /**
     * Run $entrypoint inside a {@see WorkflowContext::scope()} so any
     * downstream PhotonActivity dispatch / EventStore::append inherits the
     * triad. Returns a {@see WorkflowRunResult} carrying the entrypoint's
     * return value, the captured commands, and the closure required by
     * {@see assertNoSideEffectsDuringReplay()}.
     *
     * try/finally inside WorkflowContext::scope() guarantees the ambient
     * stack is popped even if the workflow throws — so a subsequent
     * WorkflowContext::current() returns null.
     *
     * @param  class-string  $workflowClass
     * @param  Closure(object): mixed  $entrypoint
     */
    public function runWorkflow(string $workflowClass, Closure $entrypoint): WorkflowRunResult
    {
        $ctx = $this->workflowScenarioContext ?? new WorkflowContext(
            correlationId: 'corr-'.bin2hex(random_bytes(4)),
            commandId: 'cmd-'.bin2hex(random_bytes(4)),
        );
        $this->workflowScenarioContext = $ctx;

        $instance = app($workflowClass);

        $invocation = static fn (): mixed => $entrypoint($instance);
        $scoped = static fn (): mixed => WorkflowContext::scope($ctx, $invocation);

        $returnValue = $scoped();

        return new WorkflowRunResult(
            returnValue: $returnValue,
            dispatchedCommands: $this->workflowScenarioBus?->dispatched() ?? [],
            workflowContext: $ctx,
            replayEntrypoint: $scoped,
        );
    }

    /**
     * Re-execute the captured entrypoint inside a
     * {@see ReplayContext::replaying()} scope so any branch guarded by
     * {@see \Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay::assert()}
     * fires its
     * {@see SideEffectDuringReplayException}
     * — surfaces forgotten isReplaying() guards that would otherwise duplicate
     * outbound effects on rebuild.
     */
    public function assertNoSideEffectsDuringReplay(WorkflowRunResult $run): void
    {
        /** @var ReplayContext $replay */
        $replay = app(ReplayContext::class);

        $run->replay(static fn (Closure $entrypoint): mixed => $replay->replaying($entrypoint));
    }

    public function timeSkipBy(DateInterval $delta): void
    {
        $base = $this->workflowScenarioClock?->now ?? new DateTimeImmutable;
        $this->workflowScenarioClock?->release();
        $this->workflowScenarioClock = TestClock::freeze($base->add($delta));
    }

    protected function releaseWorkflowScenario(): void
    {
        $this->workflowScenarioClock?->release();
        $this->workflowScenarioClock = null;

        if ($this->workflowScenarioBusBound) {
            app()->forgetInstance(PhotonActivity::CONTAINER_DISPATCHER_KEY);
            $this->workflowScenarioBusBound = false;
        }

        $this->workflowScenarioBus = null;
        $this->workflowScenarioContext = null;
    }
}
