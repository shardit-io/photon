<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

/**
 * Handle returned from WorkflowClient::start(): minimal workflow run identity
 * the rest of the framework needs (workflowId, runId, taskQueue) without
 * coupling to the temporal/sdk concrete WorkflowRun type.
 */
final readonly class StartedWorkflow
{
    public function __construct(
        public string $workflowClass,
        public string $workflowId,
        public string $runId,
        public string $taskQueue,
    ) {}
}
