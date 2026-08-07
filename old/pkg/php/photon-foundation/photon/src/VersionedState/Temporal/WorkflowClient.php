<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;
use Init\Photon\VersionedState\Temporal\Exceptions\TemporalUnavailableException;
use Init\Photon\VersionedState\Temporal\Exceptions\WorkflowIdentityCollisionException;
use Throwable;

/**
 * Photon-side facade over a Temporal client.
 *
 * Responsibilities (per Phase 2.14 design doc):
 *   - REFUSE to start a workflow without a WorkflowContext — raise
 *     MissingWorkflowContextException BEFORE any transport call;
 *   - stamp correlation_id + command_id as Temporal search attributes on
 *     every workflow start. Falls back to memo when the cluster lacks
 *     advanced visibility, emitting a one-time degradation warning;
 *   - expose healthcheck() / reconnect() so the worker artisan command can
 *     verify connectivity and a bounded retry loop can recover transient
 *     transport errors before giving up with TemporalUnavailableException.
 *
 * The wrapped TemporalDriver is injected so tests can assert the validated
 * arguments without a live cluster, and consumers can swap in their preferred
 * temporal/sdk wiring without this package taking a hard dep.
 */
final class WorkflowClient
{
    /**
     * @param  array{
     *     address: string,
     *     namespace: string,
     *     task_queue: string,
     *     search_attributes_enabled: bool,
     *     reconnect: array{max_attempts: int, base_delay_ms: int}
     * }  $config
     */
    public function __construct(
        private readonly ?TemporalDriver $driver,
        private readonly array $config,
        private readonly ?\Closure $degradationLogger = null,
    ) {}

    private bool $degradationLogged = false;

    /**
     * Start a workflow. Validates WorkflowContext presence, then delegates
     * to the driver with a deterministic workflowId plus correlation_id +
     * command_id attached as searchAttributes (or memo when advanced
     * visibility is unavailable).
     */
    public function start(string $workflowClass, ?WorkflowContext $ctx, mixed ...$args): StartedWorkflow
    {
        if ($ctx === null) {
            throw MissingWorkflowContextException::forWorkflowClass($workflowClass);
        }

        $driver = $this->requireDriver($workflowClass);

        $configEnabled = (bool) ($this->config['search_attributes_enabled'] ?? false);
        $clusterSupports = $driver->supportsAdvancedVisibility();
        $advanced = $configEnabled && $clusterSupports;

        $triad = [
            'correlation_id' => $ctx->correlationId,
            'command_id' => $ctx->commandId,
        ];

        $searchAttributes = $advanced ? $triad : [];
        $memo = $advanced ? [] : $triad;

        if (! $advanced) {
            // Branch the message so an operator chasing an ES outage can tell
            // it apart from a deliberately disabled config flag (incident
            // triage signal).
            $reason = ! $configEnabled
                ? 'photon.versioned_state.temporal.search_attributes_enabled=false; using memo for correlation_id/command_id.'
                : 'Temporal cluster lacks advanced visibility (no Elasticsearch); falling back to memo for correlation_id/command_id.';
            $this->logDegradationOnce($reason);
        }

        $startedWorkflow = $driver->startWorkflow(
            $this->deriveWorkflowId($workflowClass, $ctx),
            $workflowClass,
            (string) ($this->config['task_queue'] ?? 'default'),
            $searchAttributes,
            $memo,
            array_values($args),
        );

        if ($startedWorkflow->workflowClass !== $workflowClass) {
            throw WorkflowIdentityCollisionException::forWorkflowId(
                $startedWorkflow->workflowId,
                $workflowClass,
                $startedWorkflow->workflowClass,
            );
        }

        return $startedWorkflow;
    }

    public function isConfigured(): bool
    {
        return $this->driver !== null && ($this->config['address'] ?? '') !== '';
    }

    public function healthcheck(): HealthStatus
    {
        if (! $this->isConfigured()) {
            return HealthStatus::Unconfigured;
        }

        try {
            $this->driver->ping();

            return HealthStatus::Healthy;
        } catch (Throwable) {
            return HealthStatus::Unhealthy;
        }
    }

    /**
     * Bounded reconnect loop. Retries ping() up to max_attempts with a linear
     * backoff so an artisan worker can recover a brief network blip without
     * spinning forever. Throws TemporalUnavailableException once the budget
     * is exhausted.
     */
    public function reconnect(): void
    {
        if (! $this->isConfigured()) {
            throw TemporalUnavailableException::afterAttempts(0);
        }

        $driver = $this->driver;
        assert($driver instanceof TemporalDriver);
        $maxAttempts = max(1, (int) ($this->config['reconnect']['max_attempts'] ?? 3));
        $baseDelayMs = max(0, (int) ($this->config['reconnect']['base_delay_ms'] ?? 100));

        $last = null;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $driver->ping();

                return;
            } catch (Throwable $e) {
                $last = $e;
                if ($attempt < $maxAttempts && $baseDelayMs > 0) {
                    usleep($attempt * $baseDelayMs * 1000);
                }
            }
        }

        throw TemporalUnavailableException::afterAttempts($maxAttempts, $last);
    }

    private function requireDriver(string $workflowClass): TemporalDriver
    {
        if ($this->driver === null) {
            throw new TemporalUnavailableException(sprintf(
                'WorkflowClient cannot start %s: no TemporalDriver bound — bind one in RootServiceProvider '
                .'or configure photon.versioned_state.temporal.address.',
                $workflowClass,
            ));
        }

        return $this->driver;
    }

    private function logDegradationOnce(string $message): void
    {
        if ($this->degradationLogged) {
            return;
        }
        $this->degradationLogged = true;

        if ($this->degradationLogger !== null) {
            ($this->degradationLogger)($message);
        }
    }

    /**
     * Event-driven launches must collapse retries and manual retriggers onto
     * the same Temporal identity even if the retrigger gets a fresh commandId.
     * Direct launches use the command intent id itself. Feature code that
     * intentionally fans out multiple direct workflows under one ambient
     * command must derive distinct child WorkflowContext commandIds first.
     */
    private function deriveWorkflowId(string $workflowClass, WorkflowContext $ctx): string
    {
        $workflowKey = str_replace('\\', '.', ltrim($workflowClass, '\\'));

        if ($ctx->parentEventId !== null) {
            return sprintf('event:%s:%s:%s', $ctx->parentEventId, $workflowKey, $ctx->commandId);
        }

        return sprintf('command:%s', $ctx->commandId);
    }
}
