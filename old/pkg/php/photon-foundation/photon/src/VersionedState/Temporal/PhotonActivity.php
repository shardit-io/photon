<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Temporal;

use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Temporal\Exceptions\MissingWorkflowContextException;

/**
 * Abstract base for Temporal activities that need to dispatch commands or
 * record events on Photon's CommandBus / EventStore while preserving the
 * workflow's correlation_id + cause-chain.
 *
 * The worker is expected to wrap each activity invocation in
 * WorkflowContext::scope($ctx, fn () => $activity(...)) so
 * WorkflowContext::current() returns the live context here. dispatch() then
 * seeds CausationContext::withCorrelation+withCommand exactly like the HTTP
 * EnsureCorrelationId middleware does on the request path, ensuring any
 * resulting events carry parent_event_id chained from the last appended
 * event in the same scope.
 *
 * Consumers may opt into the PHPStan ActivityDispatchContextRule advisory to
 * flag direct CommandBus::dispatch() / EventStore::append() bypasses inside
 * PhotonActivity subclasses. Helper calls through dispatch() / recordEvent()
 * remain the supported API here.
 */
abstract class PhotonActivity
{
    /**
     * Dispatch a command via the global Photon CommandBus while propagating
     * the active workflow's correlation_id + command_id. Throws when no
     * WorkflowContext is active so accidental out-of-scope dispatches
     * surface immediately rather than silently emitting orphan events.
     */
    public const string CONTAINER_DISPATCHER_KEY = 'photon.temporal.activity.dispatcher';

    protected function dispatch(Command $command): void
    {
        $this->propagate(function () use ($command): void {
            $dispatcher = $this->resolveCommandDispatcher();
            $dispatcher($command);
        });
    }

    /**
     * Run $work inside a CausationContext scope seeded from the active
     * WorkflowContext::current(). Throws if no context is active. Public
     * subclasses use this for any work that must inherit the workflow's
     * correlation_id + command_id (custom dispatchers, saga compensation
     * branches, etc.) — it is the same scope dispatch()/recordEvent() open.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    protected function propagate(\Closure $work): mixed
    {
        $ctx = WorkflowContext::current();
        if ($ctx === null) {
            throw MissingWorkflowContextException::forActivityDispatch(static::class);
        }

        // Use the SAME CausationContext instance scope() seeded — pinned on
        // the WorkflowContextStack frame so a non-singleton container binding
        // cannot drop us onto a fresh instance the workflow body never saw.
        $causation = WorkflowContext::currentCausation() ?? $this->resolveCausation();

        return $causation->withCorrelation(
            $ctx->correlationId,
            fn () => $causation->withCommand($ctx->commandId, $work),
        );
    }

    /**
     * Append a domain event directly via the EventStore singleton while
     * propagating the active workflow's correlation_id + command_id +
     * parent_event_id.
     *
     * This bypasses the CommandBus (no handler registration required) and is
     * intended for activities whose semantic is "record that X happened in
     * Temporal-land" — e.g. saga step results that are not a command.
     */
    protected function recordEvent(
        Event $event,
        string $aggregateType,
        string $aggregateId,
        ?int $expectedAggregateVersion = null,
    ): void {
        $this->propagate(function () use ($event, $aggregateType, $aggregateId, $expectedAggregateVersion): void {
            $this->resolveEventStore()->append($event, $aggregateType, $aggregateId, $expectedAggregateVersion);
        });
    }

    protected function resolveCommandBus(): CommandBus
    {
        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);

        return $bus;
    }

    /**
     * Resolve the closure used to dispatch a Command. Default: the global
     * CommandBus singleton. Tests / saga compensation paths may bind a
     * custom dispatcher under the CONTAINER_DISPATCHER_KEY container alias
     * (e.g. `app()->instance(PhotonActivity::CONTAINER_DISPATCHER_KEY, fn (Command $c) => …)`).
     *
     * @return \Closure(Command): void
     */
    protected function resolveCommandDispatcher(): \Closure
    {
        $container = app();
        if ($container->bound(self::CONTAINER_DISPATCHER_KEY)) {
            $dispatcher = $container->make(self::CONTAINER_DISPATCHER_KEY);
            if ($dispatcher instanceof \Closure) {
                return $dispatcher;
            }
        }

        $bus = $this->resolveCommandBus();

        return static fn (Command $c) => $bus->dispatch($c);
    }

    protected function resolveCausation(): CausationContext
    {
        /** @var CausationContext $causation */
        $causation = app(CausationContext::class);

        return $causation;
    }

    protected function resolveEventStore(): EventStore
    {
        /** @var EventStore $store */
        $store = app(EventStore::class);

        return $store;
    }
}
