<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use LogicException;

final class RebuildReplayRunner
{
    public function __construct(
        private readonly RebuildRegistry $registry,
        private readonly OperationalGuards $guards,
        private readonly EventStore $events,
        private readonly Metrics $metrics,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return array{dryRun:bool,type:string,sourceTarget:string,target:string,currentLiveTarget:string}
     */
    public function preview(string $type, string $target): array
    {
        $definition = $this->resolveDefinition($type, $target);

        return [
            'dryRun' => true,
            'type' => $type,
            'sourceTarget' => $definition->sourceTarget(),
            'target' => $target,
            'currentLiveTarget' => $definition->currentLiveTarget(),
        ];
    }

    /**
     * @return array{operationId:string,type:string,target:string,phase:string,latestLagMs:?int,appliedAppendOrder:?int}
     */
    public function start(string $type, string $target): array
    {
        $definition = $this->resolveDefinition($type, $target);
        $this->guards->assertCanStartRebuild();

        $operationId = (string) Str::uuid7();
        $started = false;
        $startedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        try {
            DB::connection($this->db->getName())->transaction(function () use ($operationId, $type, $target, $definition): void {
                $this->appendOperationEvent(
                    $operationId,
                    Operation::start(
                        kind: 'rebuild.replay',
                        parameters: [
                            'projection_type' => $type,
                            'source_target' => $definition->sourceTarget(),
                            'target' => $target,
                        ],
                        reversibility: Reversibility::Irreversible,
                        actor: 'System',
                    ),
                    0,
                );

                $this->guards->create($operationId, $type, $definition->sourceTarget(), $target);
                $this->guards->acquireThrottleLease($operationId, 'photon:replay');
            });
            $started = true;

            $definition->prepare($target);
            $result = $definition->backfill($target);
            $state = $this->guards->recordBatch(
                $operationId,
                $result->caughtUp ? OperationalGuards::PHASE_CAUGHT_UP : OperationalGuards::PHASE_BACKFILL,
                $result,
                $startedAt,
            );
            $this->emitLagMetric($state);

            $this->appendOperationEvent(
                $operationId,
                Operation::reconstitute($this->events->loadStream(Operation::TYPE, $operationId))->complete(),
                1,
            );

            return [
                'operationId' => $operationId,
                'type' => $type,
                'target' => $target,
                'phase' => $state['phase'],
                'latestLagMs' => $state['latest_lag_ms'],
                'appliedAppendOrder' => $state['applied_append_order'],
            ];
        } catch (\Throwable $exception) {
            if ($started) {
                try {
                    $this->appendOperationEvent(
                        $operationId,
                        Operation::reconstitute($this->events->loadStream(Operation::TYPE, $operationId))->fail($exception->getMessage()),
                        1,
                    );
                } catch (\Throwable) {
                    // Preserve the original failure.
                }
            }

            throw $exception;
        }
    }

    private function appendOperationEvent(string $operationId, Event $event, int $expectedVersion): void
    {
        $this->events->append(
            $event,
            Operation::TYPE,
            $operationId,
            $expectedVersion,
            new AppendContext(operationId: $operationId),
        );
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function emitLagMetric(array $state): void
    {
        if (! is_int($state['latest_lag_ms'])) {
            return;
        }

        $this->metrics->gauge(MetricNames::PROJECTION_LAG, $state['latest_lag_ms'] / 1000, [
            'projection_type' => $state['projection_type'],
            'rebuild_operation_id' => $state['rebuild_operation_id'],
            'target' => $state['target'],
            'phase' => $state['phase'],
        ]);
    }

    private function resolveDefinition(string $type, string $target): RebuildDefinition
    {
        $type = trim($type);
        $target = trim($target);

        if ($target === '') {
            throw new LogicException('The target must be a non-empty string.');
        }

        $definition = $this->registry->for($type);

        if ($definition === null) {
            throw new LogicException(sprintf(
                'Unknown rebuild type [%s].',
                $type,
            ));
        }

        if (! in_array($target, $definition->supportedTargets(), true)) {
            throw new LogicException(sprintf(
                'Rebuild type [%s] does not support target [%s].',
                $type,
                $target,
            ));
        }

        return $definition;
    }
}
