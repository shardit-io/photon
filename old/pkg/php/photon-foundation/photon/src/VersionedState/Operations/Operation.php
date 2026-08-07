<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use DateTimeImmutable;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationFailed;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationReverted;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use LogicException;

final class Operation extends Aggregate implements InspectableAggregateState
{
    public const TYPE = 'operation';

    public const STATUS_STARTED = 'started';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REVERTED = 'reverted';

    private bool $exists = false;

    private string $status = self::STATUS_STARTED;

    private ?Reversibility $reversibility = null;

    private ?DateTimeImmutable $startedAt = null;

    private ?DateTimeImmutable $completedAt = null;

    /**
     * @var array<string, int>
     */
    private array $progress = [];

    /**
     * @var array<string, mixed>
     */
    private array $progressDetail = [];

    private ?string $failureMessage = null;

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function start(
        string $kind,
        array $parameters,
        Reversibility $reversibility,
        string $actor,
        ?string $parentOperationId = null,
        ?DateTimeImmutable $startedAt = null,
    ): OperationStarted {
        if (trim($kind) === '') {
            throw new LogicException('Operation kind must be a non-empty string.');
        }

        if (trim($actor) === '') {
            throw new LogicException('Operation actor must be a non-empty string.');
        }

        return new OperationStarted(
            kind: $kind,
            parameters: $parameters,
            reversibility: $reversibility,
            actor: $actor,
            parentOperationId: $parentOperationId,
            startedAt: $startedAt ?? new DateTimeImmutable('now'),
        );
    }

    /**
     * @param  array<string, int>  $progress
     * @param  array<string, mixed>  $detail
     */
    public function recordProgress(
        array $progress,
        array $detail = [],
        ?DateTimeImmutable $recordedAt = null,
    ): OperationProgress {
        $this->assertStarted();

        return new OperationProgress(
            progress: $progress,
            recordedAt: $recordedAt ?? new DateTimeImmutable('now'),
            detail: $detail,
        );
    }

    public function complete(?DateTimeImmutable $completedAt = null): OperationCompleted
    {
        $this->assertStarted();

        return new OperationCompleted($completedAt ?? new DateTimeImmutable('now'));
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    public function fail(
        string $message,
        array $detail = [],
        ?DateTimeImmutable $completedAt = null,
    ): OperationFailed {
        $this->assertStarted();

        if (trim($message) === '') {
            throw new LogicException('Operation failure message must be a non-empty string.');
        }

        return new OperationFailed(
            $message,
            $completedAt ?? new DateTimeImmutable('now'),
            $detail,
        );
    }

    public function revert(?string $reason = null, ?DateTimeImmutable $completedAt = null): OperationReverted
    {
        if (! $this->exists) {
            throw new LogicException('Operation does not exist.');
        }

        if ($this->reversibility !== Reversibility::StateOnly) {
            throw new LogicException('Only state-only operations can be reverted.');
        }

        if (! in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true)) {
            throw new LogicException('Operation can only be reverted after completion or failure.');
        }

        return new OperationReverted($reason, $completedAt ?? new DateTimeImmutable('now'));
    }

    public function status(): string
    {
        return $this->status;
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'status' => $this->status,
            'reversibility' => $this->reversibility?->value,
            'started_at' => $this->startedAt?->format('Y-m-d\\TH:i:s.uP'),
            'completed_at' => $this->completedAt?->format('Y-m-d\\TH:i:s.uP'),
            'progress' => $this->progress,
            'progress_detail' => $this->progressDetail,
            'failure_message' => $this->failureMessage,
        ];
    }

    protected function applyOperationStarted(OperationStarted $event): void
    {
        $this->exists = true;
        $this->status = self::STATUS_STARTED;
        $this->reversibility = $event->reversibility;
        $this->startedAt = $event->startedAt;
        $this->completedAt = null;
        $this->progress = [];
        $this->progressDetail = [];
        $this->failureMessage = null;
    }

    protected function applyOperationProgress(OperationProgress $event): void
    {
        $this->progress = $event->progress;
        $this->progressDetail = $event->detail;
    }

    protected function applyOperationCompleted(OperationCompleted $event): void
    {
        $this->status = self::STATUS_COMPLETED;
        $this->completedAt = $event->completedAt;
        $this->failureMessage = null;
    }

    protected function applyOperationFailed(OperationFailed $event): void
    {
        $this->status = self::STATUS_FAILED;
        $this->completedAt = $event->completedAt;
        $this->progressDetail = $event->detail;
        $this->failureMessage = $event->message;
    }

    protected function applyOperationReverted(OperationReverted $event): void
    {
        $this->status = self::STATUS_REVERTED;
        $this->completedAt = $event->completedAt;
        $this->failureMessage = null;
    }

    private function assertStarted(): void
    {
        if (! $this->exists) {
            throw new LogicException('Operation does not exist.');
        }

        if ($this->status !== self::STATUS_STARTED) {
            throw new LogicException(sprintf(
                'Operation is already terminal with status [%s].',
                $this->status,
            ));
        }
    }
}
