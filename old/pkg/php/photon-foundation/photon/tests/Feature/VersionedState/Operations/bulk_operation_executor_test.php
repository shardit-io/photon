<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Operations\BulkOperationCommand;
use Init\Photon\VersionedState\Operations\BulkOperationExecutor;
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

final class BulkOperationExecutorCompensationWorkflow extends CompensatingWorkflow {}

final class BulkOperationExecutorProbeCommand extends Command
{
    public function __construct(
        public readonly string $itemId,
    ) {
        parent::__construct();
    }
}

final class BulkOperationExecutorProbeHandler
{
    /** @var list<string> */
    public static array $handled = [];

    public function handle(BulkOperationExecutorProbeCommand $command): void
    {
        self::$handled[] = $command->itemId;
    }
}

final class BulkOperationExecutorProbeBulkCommand extends BulkOperationCommand
{
    /**
     * @param  list<string>  $items
     * @param  array<string, mixed>  $reversibilityContext
     * @param  list<string>  $documentKeys
     */
    public function __construct(
        private readonly Reversibility $reversibility,
        private readonly array $reversibilityContext,
        private readonly array $documentKeys,
        private readonly array $items = ['item-1', 'item-2'],
    ) {
        parent::__construct();
    }

    public function operationKind(): string
    {
        return 'bulk.executor-probe';
    }

    public function reversibility(): Reversibility
    {
        return $this->reversibility;
    }

    public function operationParameters(): array
    {
        return [
            'batch' => 'executor-probe',
            'reversibility_context' => ['forged' => true],
            'authorization_document_keys' => ['forged.key'],
        ];
    }

    public function reversibilityContext(): array
    {
        return $this->reversibilityContext;
    }

    public function operationAuthorizationDocumentKeys(): array
    {
        return $this->documentKeys;
    }

    public function items(): iterable
    {
        return $this->items;
    }

    public function itemKey(mixed $item): string
    {
        return (string) $item;
    }

    public function commandForItem(mixed $item): Command
    {
        return new BulkOperationExecutorProbeCommand((string) $item);
    }
}

final class BulkOperationExecutorFakeDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,args:list<mixed>}> */
    public array $started = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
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

beforeEach(function (): void {
    BulkOperationExecutorProbeHandler::$handled = [];
    app(CommandBus::class)->register(BulkOperationExecutorProbeCommand::class, BulkOperationExecutorProbeHandler::class);
    app(SagaRegistry::class)->register(BulkOperationExecutorCompensationWorkflow::class);
});

function bulkOperationExecutorContext(string $actor): WorkflowContext
{
    return new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: $actor);
}

it('persists compensation metadata and authorization document keys for command-driven bulk operations', function (): void {
    $driver = new BulkOperationExecutorFakeDriver;
    bindBulkOperationExecutorWorkflowClient($driver);
    allowBulkOperationExecutorDocumentKeys(['publications.blog', 'publications.news']);

    $result = app(BulkOperationExecutor::class)->run(
        new BulkOperationExecutorProbeBulkCommand(
            reversibility: Reversibility::Compensating,
            reversibilityContext: [
                'compensation_workflow' => BulkOperationExecutorCompensationWorkflow::class,
                'compensation_label' => 'Attempt executor compensation',
            ],
            documentKeys: ['publications.blog', 'publications.news'],
        ),
        bulkOperationExecutorContext('Admin:user-1|Casey'),
    );

    $operation = OperationView::query()->findOrFail($result->operationId);

    expect(BulkOperationExecutorProbeHandler::$handled)->toBe(['item-1', 'item-2'])
        ->and($operation->status)->toBe(Operation::STATUS_COMPLETED)
        ->and($operation->parameters)->toMatchArray([
            'batch' => 'executor-probe',
            'reversibility_context' => [
                'compensation_workflow' => BulkOperationExecutorCompensationWorkflow::class,
                'compensation_label' => 'Attempt executor compensation',
            ],
            'authorization_document_keys' => ['publications.blog', 'publications.news'],
        ]);

    $childOperationId = app(OperationReverter::class)->revert(
        $result->operationId,
        bulkOperationExecutorContext('Admin:user-1|Casey'),
    );

    $child = OperationView::query()->findOrFail($childOperationId);

    expect($driver->started)->toHaveCount(1)
        ->and($driver->started[0]['workflow'])->toBe(BulkOperationExecutorCompensationWorkflow::class)
        ->and($child->reversibility)->toBe(Reversibility::Irreversible)
        ->and($child->parameters)->toMatchArray([
            'original_operation_id' => $result->operationId,
            'authorization_document_keys' => ['publications.blog', 'publications.news'],
        ]);
});

it('persists irreversible metadata for command-driven bulk operations and blocks direct revert', function (): void {
    allowBulkOperationExecutorDocumentKeys(['publications.blog']);

    $result = app(BulkOperationExecutor::class)->run(
        new BulkOperationExecutorProbeBulkCommand(
            reversibility: Reversibility::Irreversible,
            reversibilityContext: [
                'reason' => 'Messages may already be delivered outside Photon.',
                'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
            ],
            documentKeys: ['publications.blog'],
            items: ['item-3'],
        ),
        bulkOperationExecutorContext('Admin:user-3|Casey'),
    );

    $operation = OperationView::query()->findOrFail($result->operationId);

    expect($operation->parameters)->toMatchArray([
        'batch' => 'executor-probe',
        'reversibility_context' => [
            'reason' => 'Messages may already be delivered outside Photon.',
            'suggested_action' => 'Run a follow-up notification that corrects or supersedes the earlier message.',
        ],
        'authorization_document_keys' => ['publications.blog'],
    ]);

    expect(fn () => app(OperationReverter::class)->revert(
        $result->operationId,
        bulkOperationExecutorContext('Admin:user-3|Casey'),
    ))->toThrow(
        LogicException::class,
        'This operation is irreversible. Messages may already be delivered outside Photon. Suggested action: Run a follow-up notification that corrects or supersedes the earlier message.',
    );

    expect(DB::table('operations')->where('parent_operation_id', $result->operationId)->count())->toBe(0);
});

function bindBulkOperationExecutorWorkflowClient(TemporalDriver $driver): void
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
 * @param  list<string>  $documentKeys
 */
function allowBulkOperationExecutorDocumentKeys(array $documentKeys): void
{
    app()->instance(PhotonMutationAccess::class, new class($documentKeys) implements PhotonMutationAccess
    {
        /**
         * @param  list<string>  $documentKeys
         */
        public function __construct(
            private readonly array $documentKeys,
        ) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->documentKeys, true)) {
                throw new AuthorizationException(sprintf(
                    'You are not allowed to manage [%s].',
                    $documentKey,
                ));
            }

            return 'Admin:user-1|Casey';
        }
    });
}
