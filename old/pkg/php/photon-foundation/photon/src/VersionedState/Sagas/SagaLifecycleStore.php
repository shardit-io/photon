<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class SagaLifecycleStore
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_STARTED = 'started';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_COMPENSATING = 'compensating';

    public const STATUS_COMPENSATED = 'compensated';

    public const STATUS_DEAD_LETTERED = 'dead_lettered';

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markStarted(string $eventId, string $workflowClass, string $workflowId, string $runId, string $taskQueue): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_STARTED,
            'failure_message' => null,
            'last_attempted_at' => $timestamp,
            'started_at' => $timestamp,
            'started_workflow_id' => $workflowId,
            'started_run_id' => $runId,
            'task_queue' => $taskQueue,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markLaunchFailed(string $eventId, string $workflowClass, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_FAILED,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => $timestamp,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markRetrying(string $eventId, string $workflowClass, int $retryCount, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_RETRYING,
            'retry_count' => $retryCount,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => null,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markCompensating(string $eventId, string $workflowClass, int $retryCount, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_COMPENSATING,
            'retry_count' => $retryCount,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => null,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markCompleted(string $eventId, string $workflowClass, int $retryCount = 0): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_COMPLETED,
            'retry_count' => $retryCount,
            'failure_message' => null,
            'last_attempted_at' => $timestamp,
            'terminal_at' => $timestamp,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markCompensated(string $eventId, string $workflowClass, int $retryCount, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_COMPENSATED,
            'retry_count' => $retryCount,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => $timestamp,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markFailed(string $eventId, string $workflowClass, int $retryCount, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_FAILED,
            'retry_count' => $retryCount,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => $timestamp,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function markDeadLettered(string $eventId, string $workflowClass, int $retryCount, string $message): void
    {
        $timestamp = new DateTimeImmutable('now');

        $this->update($eventId, $workflowClass, [
            'status' => self::STATUS_DEAD_LETTERED,
            'retry_count' => $retryCount,
            'failure_message' => $message,
            'last_attempted_at' => $timestamp,
            'terminal_at' => $timestamp,
        ], $timestamp);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     * @param  array<string, mixed>  $attributes
     */
    private function update(string $eventId, string $workflowClass, array $attributes, DateTimeImmutable $timestamp): void
    {
        $this->connection()->table(PersistedEventSagaStarter::TABLE)
            ->where('event_id', $eventId)
            ->where('workflow_class', $workflowClass)
            ->update([
                ...$attributes,
                'updated_at' => $timestamp,
            ]);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
