<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing;

use Closure;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

/**
 * Captured result of a workflow entrypoint executed under
 * {@see Concerns\InteractsWithWorkflow::runWorkflow()}. Carries the return
 * value, the WorkflowContext that was active during the run, the captured
 * dispatched commands (when a {@see FakeCommandBus} was bound), and the
 * caller-supplied entrypoint closure — used by
 * {@see Concerns\InteractsWithWorkflow::assertNoSideEffectsDuringReplay()}
 * to re-execute the workflow body inside a ReplayContext::replaying() scope.
 */
final class WorkflowRunResult
{
    /**
     * @param  list<Command>  $dispatchedCommands
     * @param  Closure(): mixed  $replayEntrypoint
     */
    public function __construct(
        public readonly mixed $returnValue,
        public readonly array $dispatchedCommands,
        public readonly WorkflowContext $workflowContext,
        public readonly Closure $replayEntrypoint,
    ) {}

    public function returnValue(): mixed
    {
        return $this->returnValue;
    }

    /**
     * @return list<Command>
     */
    public function dispatchedCommands(): array
    {
        return $this->dispatchedCommands;
    }

    public function workflowContext(): WorkflowContext
    {
        return $this->workflowContext;
    }

    /**
     * Re-run the captured entrypoint via $replayer (the trait wraps the
     * invocation in a ReplayContext::replaying() scope).
     *
     * @param  Closure(Closure): mixed  $replayer
     */
    public function replay(Closure $replayer): mixed
    {
        return $replayer($this->replayEntrypoint);
    }
}
