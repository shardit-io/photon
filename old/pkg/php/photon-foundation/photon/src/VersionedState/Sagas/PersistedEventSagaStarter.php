<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class PersistedEventSagaStarter
{
    public const TABLE = 'photon_saga_starts';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SagaRegistry $registry,
        private readonly WorkflowClient $workflows,
        private readonly SagaLifecycleStore $lifecycle,
        private readonly StoredEventHydrator $storedEvents,
    ) {}

    public function capture(
        Event $event,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        ?string $operationId = null,
    ): void {
        $workflowClasses = $this->registry->workflowClassesForStartEvent($event::class);
        if ($workflowClasses === []) {
            return;
        }

        $now = new DateTimeImmutable('now');
        $insertedWorkflows = [];

        foreach ($workflowClasses as $workflowClass) {
            $inserted = (bool) $this->connection()->table(self::TABLE)->insertOrIgnore([
                'event_id' => $event->eventId,
                'event_type' => $event::class,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'aggregate_version' => $aggregateVersion,
                'workflow_class' => $workflowClass,
                'status' => SagaLifecycleStore::STATUS_PENDING,
                'retry_count' => 0,
                'failure_message' => null,
                'last_attempted_at' => null,
                'started_at' => null,
                'terminal_at' => null,
                'started_workflow_id' => null,
                'started_run_id' => null,
                'task_queue' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted) {
                $insertedWorkflows[] = $workflowClass;
            }
        }

        if ($insertedWorkflows === []) {
            return;
        }

        $this->connection()->afterCommit(function () use ($insertedWorkflows, $event, $aggregateType, $aggregateId, $aggregateVersion, $operationId): void {
            $start = new SagaStart($event, $aggregateType, $aggregateId, $aggregateVersion, $operationId);
            $failures = [];

            foreach ($insertedWorkflows as $workflowClass) {
                try {
                    $this->startWorkflow($workflowClass, $start);
                } catch (\Throwable $exception) {
                    $failures[] = $exception;
                }
            }

            if ($failures !== []) {
                throw $failures[0];
            }
        });
    }

    /**
     * Re-attempt a previously captured workflow start using the persisted saga
     * row plus the original stored domain event as the source of truth. This
     * models manual retriggers and recovery after the process crashed after
     * Temporal accepted the workflow start but before Photon persisted the
     * started_* markers.
     *
     * @param  class-string<Saga>  $workflowClass
     */
    public function retrigger(string $eventId, string $workflowClass): void
    {
        $record = $this->connection()->table(self::TABLE)
            ->where('event_id', $eventId)
            ->where('workflow_class', $workflowClass)
            ->first();

        if ($record === null) {
            throw new \InvalidArgumentException(sprintf(
                'No persisted saga start exists for event [%s] and workflow [%s].',
                $eventId,
                $workflowClass,
            ));
        }

        $eventRow = $this->connection()->table(EventStore::TABLE)
            ->where('event_id', $eventId)
            ->first();

        if ($eventRow === null) {
            throw new \RuntimeException(sprintf(
                'Stored event [%s] is missing for saga workflow [%s].',
                $eventId,
                $workflowClass,
            ));
        }

        $envelope = StoredEventEnvelope::fromDatabaseRow($eventRow);

        $start = new SagaStart(
            event: $this->storedEvents->hydrate($envelope),
            aggregateType: (string) $record->aggregate_type,
            aggregateId: (string) $record->aggregate_id,
            aggregateVersion: (int) $record->aggregate_version,
            operationId: $envelope->operationId,
        );

        $this->startWorkflow($workflowClass, $start);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    private function startWorkflow(string $workflowClass, SagaStart $start): void
    {
        if (! $this->workflows->isConfigured()) {
            $this->lifecycle->markLaunchFailed(
                $start->eventId(),
                $workflowClass,
                'Temporal workflow execution is unconfigured.',
            );

            return;
        }

        $workflowContext = new WorkflowContext(
            correlationId: $start->event()->metadata->correlationId ?? $start->eventId(),
            commandId: $start->event()->metadata->commandId ?? $start->eventId(),
            parentEventId: $start->eventId(),
            actor: $start->event()->metadata->actor,
            operationId: $start->operationId(),
        );

        try {
            $started = $this->workflows->start(
                $workflowClass,
                $workflowContext,
                $workflowContext,
                $start,
            );

            $this->lifecycle->markStarted(
                $start->eventId(),
                $workflowClass,
                $started->workflowId,
                $started->runId,
                $started->taskQueue,
            );
        } catch (\Throwable $exception) {
            $this->lifecycle->markLaunchFailed(
                $start->eventId(),
                $workflowClass,
                $this->truncateFailureMessage($exception),
            );

            if (function_exists('report')) {
                report($exception);
            }

            throw $exception;
        }
    }

    private function truncateFailureMessage(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        if ($message === '') {
            $message = $exception::class;
        }

        return mb_substr($message, 0, 1000);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
