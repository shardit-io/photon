<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

/**
 * Thin port between WorkflowClient and a concrete Temporal SDK adapter.
 *
 * The package does not require temporal/sdk directly so consumers can pull
 * it in only when they actually run a Temporal cluster. A real adapter wraps
 * Temporal\Client\WorkflowClient; tests inject a fake to assert that
 * start() received the validated WorkflowContext + search attributes / memo.
 *
 * Implementations should:
 *   - throw any transport error from start() / ping() so WorkflowClient can
 *     translate it into a TemporalUnavailableException after exhausting
 *     reconnect attempts;
 *   - normalize Temporal "workflow already started" / duplicate-start
 *     responses back into the canonical StartedWorkflow for the accepted
 *     execution instead of surfacing the raw conflict to callers;
 *   - return true from supportsAdvancedVisibility() only when the cluster
 *     has Elasticsearch wired and registered search attributes.
 */
interface TemporalDriver
{
    /**
     * @param  non-empty-string  $workflowId
     * @param  array<string, scalar|null>  $searchAttributes
     * @param  array<string, scalar|null>  $memo
     * @param  list<mixed>  $args
     */
    public function startWorkflow(
        string $workflowId,
        string $workflowClass,
        string $taskQueue,
        array $searchAttributes,
        array $memo,
        array $args,
    ): StartedWorkflow;

    /**
     * Lightweight ping of the Temporal frontend. Implementations should
     * throw on transport error.
     */
    public function ping(): void;

    public function supportsAdvancedVisibility(): bool;
}
