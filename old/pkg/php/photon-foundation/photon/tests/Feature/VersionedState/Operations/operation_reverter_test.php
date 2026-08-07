<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Operations\CompensationConfirmModal;
use Init\Photon\Filament\Operations\Tables\OperationsTable;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\CompensatingWorkflow;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class OperationReverterCompensationWorkflow extends CompensatingWorkflow {}

beforeEach(function (): void {
    app(SagaRegistry::class)->register(OperationReverterCompensationWorkflow::class);
});

function operationReverterContext(string $actor): WorkflowContext
{
    return new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: $actor);
}

final class OperationReverterFakeDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,args:list<mixed>}> */
    public array $started = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function __construct(
        private readonly ?string $failureMessage = null,
    ) {}

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        if ($this->failureMessage !== null) {
            throw new RuntimeException($this->failureMessage);
        }

        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->started[] = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow($workflowClass, $workflowId, 'run-id', $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

it('starts a compensation workflow for a terminal compensating operation without reverting the original row', function (): void {
    $driver = new OperationReverterFakeDriver;
    bindOperationReverterWorkflowClient($driver);

    $operationId = createTerminalOperation(
        reversibility: Reversibility::Compensating,
        parameters: [
            'reversibility_context' => [
                'compensation_workflow' => OperationReverterCompensationWorkflow::class,
                'compensation_label' => 'Attempt publication compensation',
            ],
        ],
    );

    $childOperationId = app(OperationReverter::class)->revert(
        $operationId,
        operationReverterContext('Admin:user-1|Casey'),
    );

    $child = OperationView::query()->findOrFail($childOperationId);
    $original = OperationView::query()->findOrFail($operationId);

    expect($driver->started)->toHaveCount(1)
        ->and($driver->started[0]['workflow'])->toBe(OperationReverterCompensationWorkflow::class)
        ->and($driver->started[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($driver->started[0]['args'][0]->operationId)->toBe($childOperationId)
        ->and($driver->started[0]['args'][1])->toBe($operationId)
        ->and($driver->started[0]['args'][2])->toBe($childOperationId)
        ->and($child->parent_operation_id)->toBe($operationId)
        ->and($child->status)->toBe(Operation::STATUS_STARTED)
        ->and($child->reversibility)->toBe(Reversibility::Irreversible)
        ->and(OperationsTable::revertDisabled($child))->toBeTrue()
        ->and(OperationsTable::revertGuidance($child))->toContain('audit records')
        ->and($original->status)->toBe(Operation::STATUS_COMPLETED)
        ->and(DB::table('operations')->where('id', $operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED);
});

it('marks the child operation as failed when compensation workflow launch fails', function (): void {
    bindOperationReverterWorkflowClient(new OperationReverterFakeDriver('temporal frontend unavailable'));

    $operationId = createTerminalOperation(
        reversibility: Reversibility::Compensating,
        parameters: [
            'reversibility_context' => [
                'compensation_workflow' => OperationReverterCompensationWorkflow::class,
            ],
        ],
    );

    expect(fn () => app(OperationReverter::class)->revert(
        $operationId,
        operationReverterContext('Admin:user-2|Casey'),
    ))->toThrow(LogicException::class, 'Compensation workflow ['.OperationReverterCompensationWorkflow::class.'] could not be started: temporal frontend unavailable');

    $child = OperationView::query()
        ->where('parent_operation_id', $operationId)
        ->first();

    expect($child)->not->toBeNull()
        ->and($child?->status)->toBe(Operation::STATUS_FAILED)
        ->and($child?->reversibility)->toBe(Reversibility::Irreversible)
        ->and(DB::table('operations')->where('id', $operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED);
});

it('rejects reverting compensation-attempt child rows even after they fail terminally', function (): void {
    bindOperationReverterWorkflowClient(new OperationReverterFakeDriver('temporal frontend unavailable'));

    $operationId = createTerminalOperation(
        reversibility: Reversibility::Compensating,
        parameters: [
            'reversibility_context' => [
                'compensation_workflow' => OperationReverterCompensationWorkflow::class,
            ],
        ],
    );

    expect(fn () => app(OperationReverter::class)->revert(
        $operationId,
        operationReverterContext('Admin:user-2|Casey'),
    ))->toThrow(LogicException::class, 'Compensation workflow ['.OperationReverterCompensationWorkflow::class.'] could not be started: temporal frontend unavailable');

    $child = OperationView::query()
        ->where('parent_operation_id', $operationId)
        ->firstOrFail();

    expect(fn () => app(OperationReverter::class)->revert(
        (string) $child->getKey(),
        operationReverterContext('Admin:user-2|Casey'),
    ))->toThrow(
        LogicException::class,
        'Compensation attempts are audit records and cannot be reverted directly. Retry the original operation instead.',
    );
});

it('rejects irreversible operations without creating child revert rows', function (): void {
    bindOperationReverterWorkflowClient(new OperationReverterFakeDriver);

    $operationId = createTerminalOperation(
        reversibility: Reversibility::Irreversible,
        parameters: [
            'reversibility_context' => [
                'reason' => 'Messages may already be delivered outside Photon.',
                'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
            ],
        ],
    );

    expect(fn () => app(OperationReverter::class)->revert(
        $operationId,
        operationReverterContext('Admin:user-3|Casey'),
    ))->toThrow(
        LogicException::class,
        'This operation is irreversible. Messages may already be delivered outside Photon. Suggested action: Run a follow-up notification that corrects or supersedes the earlier message.',
    );

    expect(DB::table('operations')->where('parent_operation_id', $operationId)->count())->toBe(0)
        ->and(DB::table('operations')->where('id', $operationId)->value('status'))->toBe(Operation::STATUS_COMPLETED);
});

it('requires operation document-key authorization before a revert decision is exposed', function (): void {
    $previousAccess = app()->make(PhotonMutationAccess::class);

    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }
    });

    try {
        $operationId = createTerminalOperation(
            reversibility: Reversibility::Irreversible,
            parameters: [
                'authorization_document_keys' => ['publications.blog'],
                'reversibility_context' => [
                    'reason' => 'Messages may already be delivered outside Photon.',
                ],
            ],
        );

        expect(fn () => app(OperationReverter::class)->revert(
            $operationId,
            operationReverterContext('Admin:user-9|Casey'),
        ))->toThrow(AuthorizationException::class, 'You are not allowed to manage [publications.blog].');
    } finally {
        app()->instance(PhotonMutationAccess::class, $previousAccess);
    }
});

it('derives compensation and irreversible guidance for the operations history surface', function (): void {
    $validCompensationId = createTerminalOperation(
        reversibility: Reversibility::Compensating,
        parameters: [
            'reversibility_context' => [
                'compensation_workflow' => OperationReverterCompensationWorkflow::class,
                'compensation_label' => 'Attempt publication compensation',
            ],
        ],
        kind: 'bulk.publish',
    );
    $invalidCompensationId = createTerminalOperation(
        reversibility: Reversibility::Compensating,
        parameters: [
            'reversibility_context' => [
                'compensation_workflow' => 'InvalidWorkflowClass',
            ],
        ],
        kind: 'bulk.publish',
    );
    $irreversibleId = createTerminalOperation(
        reversibility: Reversibility::Irreversible,
        parameters: [
            'reversibility_context' => [
                'reason' => 'Messages may already be delivered outside Photon.',
                'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
            ],
        ],
        kind: 'bulk.send-notification',
    );
    $startedStateOnlyId = createStartedOperation(Reversibility::StateOnly, kind: 'bulk.import-publications');

    $validCompensation = OperationView::query()->findOrFail($validCompensationId);
    $invalidCompensation = OperationView::query()->findOrFail($invalidCompensationId);
    $irreversible = OperationView::query()->findOrFail($irreversibleId);
    $startedStateOnly = OperationView::query()->findOrFail($startedStateOnlyId);

    expect(OperationsTable::revertDisabled($validCompensation))->toBeFalse()
        ->and(OperationsTable::revertGuidance($validCompensation))->toContain('compensation attempt')
        ->and(CompensationConfirmModal::heading($validCompensation))->toBe('Attempt compensation workflow?')
        ->and(CompensationConfirmModal::content($validCompensation))->toContain('not a direct revert')
        ->and(CompensationConfirmModal::submitLabel($validCompensation))->toBe('Attempt publication compensation')
        ->and(OperationsTable::revertDisabled($invalidCompensation))->toBeTrue()
        ->and(OperationsTable::revertGuidance($invalidCompensation))->toContain('no runnable compensation workflow')
        ->and(OperationsTable::revertDisabled($irreversible))->toBeTrue()
        ->and(OperationsTable::revertTooltip($irreversible))->toContain('Suggested action')
        ->and(OperationsTable::revertDisabled($startedStateOnly))->toBeTrue()
        ->and(OperationsTable::revertGuidance($startedStateOnly))->toContain('must finish');
});

function bindOperationReverterWorkflowClient(TemporalDriver $driver): void
{
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-default',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
}

/**
 * @param  array<string, mixed>  $parameters
 */
function createTerminalOperation(
    Reversibility $reversibility,
    array $parameters = [],
    string $kind = 'bulk.publish',
): string {
    $store = app(EventStore::class);
    $operationId = (string) Str::uuid7();
    $started = Operation::start(
        kind: $kind,
        parameters: $parameters,
        reversibility: $reversibility,
        actor: 'Admin:user-7|Casey',
    );
    $store->append($started, Operation::TYPE, $operationId, 0, new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $completed = $operation->complete();
    $store->append($completed, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    return $operationId;
}

function createStartedOperation(Reversibility $reversibility, string $kind = 'bulk.publish'): string
{
    $store = app(EventStore::class);
    $operationId = (string) Str::uuid7();
    $started = Operation::start(
        kind: $kind,
        parameters: [],
        reversibility: $reversibility,
        actor: 'Admin:user-8|Casey',
    );
    $store->append($started, Operation::TYPE, $operationId, 0, new AppendContext(operationId: $operationId));

    return $operationId;
}
