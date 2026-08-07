<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use LogicException;

final class OperationReverter
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
        private readonly Serializer $serializer,
        private readonly WorkflowClient $workflowClient,
        private readonly SagaRegistry $sagas,
        private readonly PhotonMutationAccess $mutationAccess,
    ) {}

    public function revert(string $operationId, ?WorkflowContext $workflowContext = null): string
    {
        $operation = OperationView::query()->find($operationId);

        if (! $operation instanceof OperationView) {
            throw new LogicException(sprintf(
                'Operation [%s] was not found in durable operation history.',
                $operationId,
            ));
        }

        $rootContext = $this->rootContext($operation, $workflowContext);
        $this->authorizeOperationScope($operation);

        if ($this->isCompensationAttempt($operation)) {
            throw new LogicException(
                'Compensation attempts are audit records and cannot be reverted directly. Retry the original operation instead.',
            );
        }

        if (! in_array($operation->status, [Operation::STATUS_COMPLETED, Operation::STATUS_FAILED], true)) {
            throw new LogicException(sprintf(
                'Operation [%s] must be terminal before it can be reverted.',
                $operationId,
            ));
        }

        return match ($operation->reversibility) {
            Reversibility::StateOnly => $this->revertStateOnly($operation, $rootContext),
            Reversibility::Compensating => $this->startCompensationAttempt($operation, $rootContext),
            Reversibility::Irreversible => throw new LogicException($this->irreversibleMessage($operation)),
        };
    }

    private function revertStateOnly(OperationView $operation, WorkflowContext $rootContext): string
    {
        $operationId = (string) $operation->getKey();
        $descriptors = $this->inverseDescriptorsFor($operationId);

        if ($descriptors === []) {
            throw new LogicException(sprintf(
                'Operation [%s] does not have any persisted inverse events.',
                $operationId,
            ));
        }

        $expectedVersions = $this->validateCurrentHeads($descriptors);
        $childOperationId = (string) Str::uuid7();
        $revertKind = str_starts_with($operation->kind, 'bulk.')
            ? 'bulk-revert.'.substr($operation->kind, 5)
            : 'revert.'.$operation->kind;
        $documentKeys = $this->authorizationDocumentKeys($operation);

        WorkflowContext::scope($rootContext, function () use ($operationId, $descriptors, $expectedVersions, $childOperationId, $revertKind, $documentKeys): void {
            $this->connection()->transaction(function () use ($operationId, $descriptors, $expectedVersions, $childOperationId, $revertKind, $documentKeys): void {
                $parameters = ['original_operation_id' => $operationId];

                if ($documentKeys !== []) {
                    $parameters['authorization_document_keys'] = $documentKeys;
                }

                $startEvent = Operation::start(
                    kind: $revertKind,
                    parameters: $parameters,
                    reversibility: Reversibility::StateOnly,
                    actor: WorkflowContext::current()?->actor ?? throw new LogicException('Operation revert requires a concrete actor.'),
                    parentOperationId: $operationId,
                );
                $this->events->append($startEvent, Operation::TYPE, $childOperationId, 0, new AppendContext(operationId: $childOperationId));

                $revertOperation = Operation::reconstitute([$startEvent]);
                $nextExpectedVersions = $expectedVersions;

                foreach (array_reverse($descriptors) as $descriptor) {
                    $aggregateKey = $descriptor->aggregateType.'::'.$descriptor->aggregateId;

                    $this->events->append(
                        $descriptor->toEvent($this->serializer),
                        $descriptor->aggregateType,
                        $descriptor->aggregateId,
                        $nextExpectedVersions[$aggregateKey] ?? null,
                        new AppendContext(operationId: $childOperationId),
                    );

                    if (isset($nextExpectedVersions[$aggregateKey])) {
                        $nextExpectedVersions[$aggregateKey]++;
                    }
                }

                $completed = $revertOperation->complete();
                $this->events->append($completed, Operation::TYPE, $childOperationId, $revertOperation->version(), new AppendContext(operationId: $childOperationId));

                $original = Operation::reconstitute($this->events->loadStream(Operation::TYPE, $operationId));
                $reverted = $original->revert('direct revert');
                $this->events->append($reverted, Operation::TYPE, $operationId, $original->version(), new AppendContext(operationId: $operationId));
            });
        });

        return $childOperationId;
    }

    private function startCompensationAttempt(OperationView $operation, WorkflowContext $rootContext): string
    {
        $operationId = (string) $operation->getKey();
        $workflowClass = $this->compensationWorkflowClass($operation);
        $childOperationId = (string) Str::uuid7();
        $attemptKind = str_starts_with($operation->kind, 'bulk.')
            ? 'bulk-compensation.'.substr($operation->kind, 5)
            : 'compensation.'.$operation->kind;
        $parameters = [
            'original_operation_id' => $operationId,
            'compensation_context' => $this->reversibilityContext($operation),
            'reversibility_context' => [
                'reason' => 'Compensation attempts are audit records and cannot be reverted directly.',
                'suggested_action' => 'Retry the original operation from its history entry after fixing the compensation workflow.',
            ],
        ];
        $documentKeys = $this->authorizationDocumentKeys($operation);

        if ($documentKeys !== []) {
            $parameters['authorization_document_keys'] = $documentKeys;
        }

        WorkflowContext::scope($rootContext, function () use ($attemptKind, $parameters, $childOperationId, $operationId): void {
            $this->connection()->transaction(function () use ($attemptKind, $parameters, $childOperationId, $operationId): void {
                $startEvent = Operation::start(
                    kind: $attemptKind,
                    parameters: $parameters,
                    reversibility: Reversibility::Irreversible,
                    actor: WorkflowContext::current()?->actor ?? throw new LogicException('Operation compensation requires a concrete actor.'),
                    parentOperationId: $operationId,
                );

                $this->events->append(
                    $startEvent,
                    Operation::TYPE,
                    $childOperationId,
                    0,
                    new AppendContext(operationId: $childOperationId),
                );
            });
        });

        $workflowContext = new WorkflowContext(
            correlationId: $rootContext->correlationId,
            commandId: (string) Str::uuid7(),
            parentEventId: $rootContext->parentEventId,
            actor: $rootContext->actor,
            operationId: $childOperationId,
        );

        try {
            $this->workflowClient->start(
                $workflowClass,
                $workflowContext,
                $workflowContext,
                $operationId,
                $childOperationId,
            );
        } catch (\Throwable $exception) {
            $this->markCompensationAttemptFailed($childOperationId, $exception->getMessage());

            throw new LogicException(sprintf(
                'Compensation workflow [%s] could not be started: %s',
                $workflowClass,
                $exception->getMessage(),
            ), previous: $exception);
        }

        return $childOperationId;
    }

    /**
     * @return list<InverseEventDescriptor>
     */
    private function inverseDescriptorsFor(string $operationId): array
    {
        $descriptors = [];

        foreach ($this->events->loadByOperation($operationId) as $event) {
            foreach ($event->metadata->inverseEvents as $descriptor) {
                $descriptors[] = InverseEventDescriptor::fromArray($descriptor);
            }
        }

        return $descriptors;
    }

    /**
     * @param  list<InverseEventDescriptor>  $descriptors
     * @return array<string, int>
     */
    private function validateCurrentHeads(array $descriptors): array
    {
        $latestSourceEvents = [];

        foreach ($descriptors as $descriptor) {
            $latestSourceEvents[$descriptor->aggregateType.'::'.$descriptor->aggregateId] = $descriptor->sourceEventId;
        }

        $expectedVersions = [];

        foreach ($latestSourceEvents as $aggregateKey => $sourceEventId) {
            [$aggregateType, $aggregateId] = explode('::', $aggregateKey, 2);

            $latest = $this->connection()->table(EventStore::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('release_id')
                ->orderByDesc('aggregate_version')
                ->orderByDesc('recorded_at')
                ->orderByDesc('event_id')
                ->first(['event_id', 'aggregate_version']);

            if ($latest === null || (string) $latest->event_id !== $sourceEventId) {
                throw new LogicException(sprintf(
                    'Operation revert is blocked because aggregate [%s:%s] advanced after the original operation.',
                    $aggregateType,
                    $aggregateId,
                ));
            }

            $expectedVersions[$aggregateKey] = (int) $latest->aggregate_version;
        }

        return $expectedVersions;
    }

    private function rootContext(OperationView $operation, ?WorkflowContext $workflowContext): WorkflowContext
    {
        $ambient = $workflowContext ?? WorkflowContext::current();
        $resolvedActor = $ambient?->actor ?? ActorFromAuth::resolve();

        if ($resolvedActor === null || $resolvedActor === 'System') {
            throw new LogicException(sprintf(
                'Operation [%s] revert requires a concrete actor identity.',
                $operation->id,
            ));
        }

        return new WorkflowContext(
            correlationId: $ambient?->correlationId ?? (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: $resolvedActor,
        );
    }

    private function compensationWorkflowClass(OperationView $operation): string
    {
        $workflowClass = $this->reversibilityContext($operation)['compensation_workflow'] ?? null;

        if (! is_string($workflowClass) || trim($workflowClass) === '') {
            throw new LogicException(sprintf(
                'Operation [%s] requires compensation, but no compensation workflow was persisted.',
                $operation->id,
            ));
        }

        if (! is_a($workflowClass, CompensatingWorkflow::class, true)) {
            throw new LogicException(sprintf(
                'Operation [%s] persisted an invalid compensation workflow [%s].',
                $operation->id,
                $workflowClass,
            ));
        }

        if (! $this->sagas->hasWorkflowClass($workflowClass)) {
            throw new LogicException(sprintf(
                'Operation [%s] persisted compensation workflow [%s], but it is not registered with %s.',
                $operation->id,
                $workflowClass,
                SagaRegistry::class,
            ));
        }

        return $workflowClass;
    }

    private function markCompensationAttemptFailed(string $operationId, string $message): void
    {
        $original = Operation::reconstitute($this->events->loadStream(Operation::TYPE, $operationId));
        $failed = $original->fail($message);

        $this->events->append(
            $failed,
            Operation::TYPE,
            $operationId,
            $original->version(),
            new AppendContext(operationId: $operationId),
        );
    }

    private function irreversibleMessage(OperationView $operation): string
    {
        $context = $this->reversibilityContext($operation);
        $reason = $context['reason'] ?? null;
        $suggestedAction = $context['suggested_action'] ?? null;

        $message = 'This operation is irreversible.';

        if (is_string($reason) && trim($reason) !== '') {
            $message .= ' '.$reason;
        }

        if (is_string($suggestedAction) && trim($suggestedAction) !== '') {
            $message .= ' Suggested action: '.$suggestedAction;
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    private function reversibilityContext(OperationView $operation): array
    {
        $context = $operation->parameters['reversibility_context'] ?? null;

        return is_array($context) ? $context : [];
    }

    /**
     * @return list<string>
     */
    private function authorizationDocumentKeys(OperationView $operation): array
    {
        $documentKeys = $operation->parameters['authorization_document_keys'] ?? null;

        if (! is_array($documentKeys)) {
            return [];
        }

        return array_values(array_filter(
            $documentKeys,
            static fn (mixed $documentKey): bool => is_string($documentKey) && trim($documentKey) !== '',
        ));
    }

    private function authorizeOperationScope(OperationView $operation): void
    {
        foreach ($this->authorizationDocumentKeys($operation) as $documentKey) {
            $this->mutationAccess->authorize($documentKey);
        }
    }

    private function isCompensationAttempt(OperationView $operation): bool
    {
        return $operation->parent_operation_id !== null
            && (
                str_starts_with($operation->kind, 'bulk-compensation.')
                || str_starts_with($operation->kind, 'compensation.')
            );
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
