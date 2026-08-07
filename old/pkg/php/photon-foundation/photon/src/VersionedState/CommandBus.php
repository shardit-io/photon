<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Exceptions\UnregisteredCommandException;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\SpanNames;
use Init\Photon\VersionedState\Telemetry\Tracer;

/**
 * Resolves command handlers from the Laravel container and dispatches them
 * inside a single DB::transaction so any append() rolls back atomically with
 * the handler's own work on a thrown exception.
 *
 * Pre-flight optimistic-concurrency check fires only when the Command both
 * implements AggregateScopedCommand and exposes a non-null
 * expectedAggregateVersion — otherwise it defers entirely to the handler's
 * EventStore::append calls, which still enforce their own per-aggregate
 * row lock.
 */
final class CommandBus
{
    /** @var array<class-string<Command>, class-string> */
    private array $handlers = [];

    private readonly Tracer $tracer;

    private readonly Metrics $metrics;

    public function __construct(
        private readonly Container $container,
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly CausationContext $causation,
        ?Tracer $tracer = null,
        ?Metrics $metrics = null,
    ) {
        $this->tracer = $tracer ?? new NullTracer;
        $this->metrics = $metrics ?? new NullMetrics;
    }

    /**
     * @param  class-string<Command>  $commandClass
     * @param  class-string  $handlerClass
     */
    public function register(string $commandClass, string $handlerClass): void
    {
        $this->handlers[$commandClass] = $handlerClass;
    }

    public function dispatch(Command $command, ?string $actor = null): mixed
    {
        $commandClass = $command::class;

        if (! isset($this->handlers[$commandClass])) {
            throw UnregisteredCommandException::for($commandClass);
        }

        $handlerClass = $this->handlers[$commandClass];
        $commandId = (string) Str::uuid7();

        $aggregateType = $command instanceof AggregateScopedCommand ? $command->aggregateType() : null;

        $attributes = [
            'command.class' => $commandClass,
            'command_id' => $commandId,
            'aggregate.type' => $aggregateType,
        ];

        $dispatch = function () use ($command, $handlerClass, $commandId, $commandClass, $aggregateType, $actor): mixed {
            $start = hrtime(true);
            $outcome = 'ok';
            try {
                return $this->causation->withCommand($commandId, function () use ($command, $handlerClass): mixed {
                    return $this->connection()->transaction(function () use ($command, $handlerClass): mixed {
                        $this->verifyExpectedVersion($command);

                        $handler = $this->container->make($handlerClass);

                        return $handler->handle($command);
                    });
                }, $actor);
            } catch (\Throwable $e) {
                $outcome = 'error';
                throw $e;
            } finally {
                $elapsed = (hrtime(true) - $start) / 1_000_000_000;
                $this->metrics->histogram(
                    MetricNames::COMMAND_LATENCY,
                    $elapsed,
                    array_filter([
                        'command_class' => $commandClass,
                        'aggregate_type' => $aggregateType,
                        'outcome' => $outcome,
                    ], static fn ($v) => $v !== null),
                );
            }
        };

        // CLI / queue / test paths dispatch outside an HTTP middleware scope.
        // Open a fresh correlation scope so every event appended during the
        // dispatch carries a non-null correlation_id — required by forward
        // consumers (regression suite, Filament adapter) that assert triad
        // completeness without going through HTTP.
        $traced = function () use ($dispatch, $attributes): mixed {
            // Pull the live correlation/causation triad into span attributes
            // so traces stitch end-to-end across handler → append → projector.
            $spanAttrs = $attributes + [
                'correlation_id' => $this->causation->currentCorrelationId(),
                'causation_id' => $this->causation->currentCausationId(),
            ];

            return $this->tracer->span(SpanNames::COMMAND_DISPATCH, $spanAttrs, $dispatch);
        };

        if ($this->causation->currentCorrelationId() === null) {
            return $this->causation->withCorrelation((string) Str::uuid7(), $traced);
        }

        return $traced();
    }

    private function verifyExpectedVersion(Command $command): void
    {
        if (! $command instanceof AggregateScopedCommand) {
            return;
        }
        if ($command instanceof DefersExpectedVersionCheck) {
            return;
        }
        if ($command->expectedAggregateVersion === null) {
            return;
        }

        $aggregateType = $command->aggregateType();
        $aggregateId = $command->aggregateId();

        $actual = $this->events->lockAndReadVersion($aggregateType, $aggregateId);

        if ($actual !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                $aggregateType,
                $aggregateId,
                $command->expectedAggregateVersion,
                $actual,
            );
        }
    }

    /**
     * @return array<class-string<Command>, class-string>
     */
    public function registeredHandlers(): array
    {
        return $this->handlers;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
