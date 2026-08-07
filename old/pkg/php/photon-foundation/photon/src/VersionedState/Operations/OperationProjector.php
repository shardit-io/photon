<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationFailed;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationReverted;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use LogicException;

final class OperationProjector extends Projector
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly ProjectorContext $projectorContext,
    ) {}

    protected function applyOperationStarted(OperationStarted $event): void
    {
        $this->connection()->table('operations')->updateOrInsert(
            ['id' => $this->currentAggregateId()],
            [
                'kind' => $event->kind,
                'status' => Operation::STATUS_STARTED,
                'started_at' => $this->formatTimestamp($event->startedAt),
                'completed_at' => null,
                'parameters' => $this->encodeJson($event->parameters),
                'progress' => $this->encodeJson([]),
                'progress_detail' => $this->encodeJson([]),
                'failure_message' => null,
                'parent_operation_id' => $event->parentOperationId,
                'reversibility' => $event->reversibility->value,
                'actor' => $event->actor,
            ],
        );
    }

    protected function applyOperationProgress(OperationProgress $event): void
    {
        $this->connection()->table('operations')
            ->where('id', $this->currentAggregateId())
            ->update([
                'progress' => $this->encodeJson($event->progress),
                'progress_detail' => $this->encodeJson($event->detail),
            ]);
    }

    protected function applyOperationCompleted(OperationCompleted $event): void
    {
        $this->markTerminal(Operation::STATUS_COMPLETED, $event->completedAt);
    }

    protected function applyOperationFailed(OperationFailed $event): void
    {
        $this->markTerminal(
            Operation::STATUS_FAILED,
            $event->completedAt,
            failureMessage: $event->message,
            progressDetail: $event->detail,
        );
    }

    protected function applyOperationReverted(OperationReverted $event): void
    {
        $this->markTerminal(Operation::STATUS_REVERTED, $event->completedAt);
    }

    /**
     * @param  array<string, mixed>|null  $progressDetail
     */
    private function markTerminal(
        string $status,
        DateTimeImmutable $completedAt,
        ?string $failureMessage = null,
        ?array $progressDetail = null,
    ): void {
        $payload = [
            'status' => $status,
            'completed_at' => $this->formatTimestamp($completedAt),
            'failure_message' => $failureMessage,
        ];

        if ($progressDetail !== null) {
            $payload['progress_detail'] = $this->encodeJson($progressDetail);
        }

        $this->connection()->table('operations')
            ->where('id', $this->currentAggregateId())
            ->update($payload);
    }

    private function currentAggregateId(): string
    {
        return $this->projectorContext->currentDispatch()?->aggregateId
            ?? throw new LogicException('OperationProjector requires a dispatch context.');
    }

    private function formatTimestamp(?DateTimeImmutable $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
