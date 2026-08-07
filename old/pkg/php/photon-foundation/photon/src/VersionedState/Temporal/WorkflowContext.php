<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Closure;
use Init\Photon\VersionedState\CausationContext;

/**
 * Immutable value object carrying the correlation/causation triad + actor for
 * a Temporal workflow run. Required as the FIRST parameter of every
 * PhotonWorkflow entrypoint and the FIRST argument of WorkflowClient::start().
 *
 * Ambient access via current() / scope() mirrors ReplayContext semantics —
 * scope() seeds CausationContext (withCorrelation+withCommand) so any
 * EventStore::append / CommandBus::dispatch issued from a workflow body or
 * a PhotonActivity helper inherits the same triad without manual wiring.
 *
 * Stack-based scope() supports nested workflows and is exception-safe through
 * try/finally in scope() itself; the underlying CausationContext likewise
 * cleans up on throw.
 */
final readonly class WorkflowContext
{
    public function __construct(
        public string $correlationId,
        public string $commandId,
        public ?string $parentEventId = null,
        public ?string $actor = null,
        public ?string $operationId = null,
    ) {
        if (trim($correlationId) === '') {
            throw new \InvalidArgumentException('WorkflowContext::$correlationId must be a non-empty, non-whitespace string — empty values collapse every degraded request into a single Temporal-search bucket and break incident triage.');
        }
        if (trim($commandId) === '') {
            throw new \InvalidArgumentException('WorkflowContext::$commandId must be a non-empty, non-whitespace string — empty values would defeat the per-command join key in CausationContext + Temporal search attributes.');
        }
        if ($parentEventId !== null && trim($parentEventId) === '') {
            throw new \InvalidArgumentException('WorkflowContext::$parentEventId must be null or a non-empty, non-whitespace string.');
        }
        if ($actor !== null && trim($actor) === '') {
            throw new \InvalidArgumentException('WorkflowContext::$actor must be null or a non-empty, non-whitespace string.');
        }
        if ($operationId !== null && trim($operationId) === '') {
            throw new \InvalidArgumentException('WorkflowContext::$operationId must be null or a non-empty, non-whitespace string.');
        }
    }

    public static function current(): ?self
    {
        $stack = WorkflowContextStack::stack();
        if ($stack === []) {
            return null;
        }

        return $stack[array_key_last($stack)];
    }

    /**
     * Run $work with $ctx as the ambient WorkflowContext, also seeding the
     * shared CausationContext (resolved from the Laravel container if
     * available, otherwise a fresh per-call instance — both work for the
     * scope-stack invariant). Restores the prior frame on success or throw.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function scope(self $ctx, Closure $work): mixed
    {
        $causation = self::resolveCausationContext();
        WorkflowContextStack::push($ctx, $causation);

        try {
            return $causation->withCorrelation($ctx->correlationId, function () use ($ctx, $causation, $work) {
                return $causation->withCommand($ctx->commandId, $work, $ctx->actor);
            });
        } finally {
            WorkflowContextStack::pop();
        }
    }

    /**
     * Returns the CausationContext instance that scope() seeded. Used by
     * PhotonActivity helpers so workflow + activity operate on the SAME
     * instance even if the container later returns a different binding —
     * required for correlation_id+command_id propagation to actually reach
     * downstream EventStore::append / CommandBus::dispatch.
     */
    public static function currentCausation(): ?CausationContext
    {
        return WorkflowContextStack::currentCausation();
    }

    /**
     * Convert this context to the metadata triad downstream EventStore /
     * CommandBus consumers expect. Useful when bridging into code paths that
     * do not yet read CausationContext directly.
     *
     * @return array{correlation_id: string, command_id: string, parent_event_id: ?string, actor: ?string, operation_id: ?string}
     */
    public function toCausation(): array
    {
        return [
            'correlation_id' => $this->correlationId,
            'command_id' => $this->commandId,
            'parent_event_id' => $this->parentEventId,
            'actor' => $this->actor,
            'operation_id' => $this->operationId,
        ];
    }

    /**
     * Resolve the shared CausationContext. We prefer the container binding
     * (which the package's RootServiceProvider registers as a singleton, so
     * EventStore + CommandBus + middleware see the same instance), and fall
     * back to a fresh instance only when no container is available — e.g.
     * unit tests that exercise WorkflowContext in isolation. The chosen
     * instance is then pinned to the active stack frame so the activity-side
     * helpers cannot drift onto a different instance later.
     */
    private static function resolveCausationContext(): CausationContext
    {
        if (function_exists('app')) {
            try {
                /** @var CausationContext $resolved */
                $resolved = app(CausationContext::class);

                return $resolved;
            } catch (\Throwable) {
                // fall through to a fresh instance
            }
        }

        return new CausationContext;
    }
}
