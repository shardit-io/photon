<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Releases\ScheduledReleaseWorkflow;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkerWorkflowCatalog;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class SagaRegistrationOrderPlaced extends Event
{
    public function __construct(
        public readonly string $orderId,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class SagaRegistrationOrderSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if (app(ReplayContext::class)->isReplaying()) {
            return;
        }

        if (false) {
            yield null;
        }
    }
}

final class SagaRegistrationRefundSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): Generator
    {
        if (app(ReplayContext::class)->isReplaying()) {
            return;
        }

        if (false) {
            yield null;
        }
    }
}

final class SagaRegistrationRecordingDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflowClass:string,taskQueue:string,args:list<mixed>}> */
    public array $starts = [];

    /** @var list<array{workflowId:string,workflowClass:string,taskQueue:string,args:list<mixed>}> */
    public array $attempts = [];

    /** @var list<string> */
    public array $attemptedWorkflowIds = [];

    /** @var list<string> */
    public array $normalizedConflictWorkflowIds = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public int $pingCalls = 0;

    public function __construct(
        private readonly ?string $failureMessage = null,
        private readonly bool $simulateTransportConflictOnDuplicate = false,
    ) {}

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        if ($this->failureMessage !== null) {
            throw new RuntimeException($this->failureMessage);
        }

        $this->attempts[] = [
            'workflowId' => $workflowId,
            'workflowClass' => $workflowClass,
            'taskQueue' => $taskQueue,
            'args' => $args,
        ];
        $this->attemptedWorkflowIds[] = $workflowId;

        try {
            return $this->transportStartWorkflow($workflowId, $workflowClass, $taskQueue, $args);
        } catch (SagaRegistrationTemporalAlreadyStarted $exception) {
            $this->normalizedConflictWorkflowIds[] = $workflowId;

            return $exception->startedWorkflow;
        }
    }

    /**
     * @param  list<mixed>  $args
     */
    private function transportStartWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $args): StartedWorkflow
    {
        if (isset($this->startedByWorkflowId[$workflowId])) {
            if ($this->simulateTransportConflictOnDuplicate) {
                throw new SagaRegistrationTemporalAlreadyStarted($this->startedByWorkflowId[$workflowId]);
            }

            return $this->startedByWorkflowId[$workflowId];
        }

        $this->starts[] = [
            'workflowId' => $workflowId,
            'workflowClass' => $workflowClass,
            'taskQueue' => $taskQueue,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow(
            $workflowClass,
            $workflowId,
            'run-'.count($this->starts),
            $taskQueue,
        );
    }

    public function ping(): void
    {
        $this->pingCalls++;
    }

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

final class SagaRegistrationTemporalAlreadyStarted extends RuntimeException
{
    public function __construct(
        public readonly StartedWorkflow $startedWorkflow,
    ) {
        parent::__construct('Temporal workflow already started.');
    }
}

beforeEach(function (): void {
    $driver = new SagaRegistrationRecordingDriver;

    app()->instance(TemporalDriver::class, $driver);
    app()->forgetInstance(WorkflowClient::class);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-sagas',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app()->forgetInstance(PersistedEventSagaStarter::class);
    app()->forgetInstance(EventStore::class);

    $registry = app(SagaRegistry::class);
    $registry->register(SagaRegistrationOrderSaga::class, SagaRegistrationOrderPlaced::class);
});

function sagaRegistrationAggregateId(): string
{
    return (string) Str::uuid7();
}

it('rejects duplicate workflow registrations while allowing event fan-out', function (): void {
    $registry = new SagaRegistry(app(EventTypeRegistry::class));
    $registry->register(SagaRegistrationOrderSaga::class, SagaRegistrationOrderPlaced::class);

    expect(fn () => $registry->register(SagaRegistrationOrderSaga::class))
        ->toThrow(LogicException::class, 'already registered');

    $registry->register(SagaRegistrationRefundSaga::class, SagaRegistrationOrderPlaced::class);

    expect($registry->workflowClassesForStartEvent(SagaRegistrationOrderPlaced::class))
        ->toBe([
            SagaRegistrationOrderSaga::class,
            SagaRegistrationRefundSaga::class,
        ]);
});

it('exposes direct workflows and registered sagas through the worker workflow catalog', function (): void {
    $catalog = app(WorkerWorkflowCatalog::class)->workflowClasses();

    expect($catalog)->toContain(
        ScheduledReleaseWorkflow::class,
        TwoPhaseUploadWorkflow::class,
        SagaRegistrationOrderSaga::class,
    );
});

it('captures a registered event append and starts the saga after commit with a SagaStart payload', function (): void {
    app(SagaRegistry::class)->register(SagaRegistrationRefundSaga::class, SagaRegistrationOrderPlaced::class);
    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);

    app(EventStore::class)->append($event, 'orders', $orderId, 0);

    $rows = DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->orderBy('workflow_class')
        ->get();

    $driver = app(TemporalDriver::class);
    assert($driver instanceof SagaRegistrationRecordingDriver);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->status)->toBe(SagaLifecycleStore::STATUS_STARTED)
        ->and($rows[1]->status)->toBe(SagaLifecycleStore::STATUS_STARTED)
        ->and($driver->starts)->toHaveCount(2)
        ->and($driver->pingCalls)->toBe(0)
        ->and($driver->starts[0]['workflowClass'])->toBe(SagaRegistrationOrderSaga::class)
        ->and($driver->starts[0]['workflowId'])->toBe('event:'.$event->eventId.':SagaRegistrationOrderSaga')
        ->and($driver->starts[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($driver->starts[0]['args'][1])->toBeInstanceOf(SagaStart::class)
        ->and($driver->starts[0]['args'][1]->eventId())->toBe($event->eventId)
        ->and($driver->starts[0]['args'][1]->aggregateId())->toBe($orderId)
        ->and($driver->starts[0]['args'][1]->activityKey('reserve'))->toBe($event->eventId.':reserve')
        ->and($driver->starts[1]['workflowClass'])->toBe(SagaRegistrationRefundSaga::class);
});

it('does not launch registered saga starts when the outer transaction rolls back', function (): void {
    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);

    try {
        DB::transaction(function () use ($event): void {
            app(EventStore::class)->append($event, 'orders', $event->orderId, 0);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
        // expected
    }

    $driver = app(TemporalDriver::class);
    assert($driver instanceof SagaRegistrationRecordingDriver);

    expect(DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->count())->toBe(0)
        ->and($driver->starts)->toHaveCount(0);
})->group('sagas');

it('prevents duplicate persisted saga rows for the same event id and workflow class', function (): void {
    app(SagaRegistry::class)->register(SagaRegistrationRefundSaga::class, SagaRegistrationOrderPlaced::class);
    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);

    app(EventStore::class)->append($event, 'orders', $orderId, 0);

    DB::transaction(function () use ($event): void {
        app(PersistedEventSagaStarter::class)->capture($event, 'orders', $event->orderId, 1);
    });

    $driver = app(TemporalDriver::class);
    assert($driver instanceof SagaRegistrationRecordingDriver);

    expect(DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->count())->toBe(2)
        ->and(DB::table(PersistedEventSagaStarter::TABLE)
            ->where('event_id', $event->eventId)
            ->where('workflow_class', SagaRegistrationOrderSaga::class)
            ->count())->toBe(1)
        ->and(DB::table(PersistedEventSagaStarter::TABLE)
            ->where('event_id', $event->eventId)
            ->where('workflow_class', SagaRegistrationRefundSaga::class)
            ->count())->toBe(1)
        ->and($driver->starts)->toHaveCount(2);
});

it('retrigger() reuses the canonical Temporal workflow when the persisted started marker was lost after acceptance', function (): void {
    $driver = new SagaRegistrationRecordingDriver(simulateTransportConflictOnDuplicate: true);
    app()->instance(TemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-sagas',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app()->forgetInstance(PersistedEventSagaStarter::class);
    app()->forgetInstance(EventStore::class);

    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);
    $operationId = (string) Str::uuid7();

    app(EventStore::class)->append($event, 'orders', $orderId, 0, new AppendContext(operationId: $operationId));

    $firstRow = DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->where('workflow_class', SagaRegistrationOrderSaga::class)
        ->first();

    expect($firstRow)->not->toBeNull();

    DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->where('workflow_class', SagaRegistrationOrderSaga::class)
        ->update([
            'status' => SagaLifecycleStore::STATUS_PENDING,
            'started_at' => null,
            'terminal_at' => null,
            'started_workflow_id' => null,
            'started_run_id' => null,
            'task_queue' => null,
            'failure_message' => null,
        ]);

    app(PersistedEventSagaStarter::class)->retrigger($event->eventId, SagaRegistrationOrderSaga::class);

    $retriedRow = DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->where('workflow_class', SagaRegistrationOrderSaga::class)
        ->first();

    expect($retriedRow)->not->toBeNull()
        ->and($retriedRow?->status)->toBe(SagaLifecycleStore::STATUS_STARTED)
        ->and($retriedRow?->started_workflow_id)->toBe('event:'.$event->eventId.':SagaRegistrationOrderSaga')
        ->and($retriedRow?->started_run_id)->toBe((string) $firstRow?->started_run_id)
        ->and($driver->starts)->toHaveCount(1)
        ->and($driver->pingCalls)->toBe(0)
        ->and($driver->normalizedConflictWorkflowIds)->toBe([
            'event:'.$event->eventId.':SagaRegistrationOrderSaga',
        ])
        ->and($driver->attemptedWorkflowIds)->toBe([
            'event:'.$event->eventId.':SagaRegistrationOrderSaga',
            'event:'.$event->eventId.':SagaRegistrationOrderSaga',
        ])
        ->and($driver->attempts[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($driver->attempts[0]['args'][0]->operationId)->toBe($operationId)
        ->and($driver->attempts[1]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($driver->attempts[1]['args'][0]->operationId)->toBe($operationId);
});

it('records unconfigured saga launches without attempting a Temporal ping', function (): void {
    app()->instance(WorkflowClient::class, new WorkflowClient(null, [
        'address' => '',
        'namespace' => 'default',
        'task_queue' => 'photon-sagas',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app()->forgetInstance(PersistedEventSagaStarter::class);
    app()->forgetInstance(EventStore::class);

    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);

    app(EventStore::class)->append($event, 'orders', $orderId, 0);

    $row = DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->where('workflow_class', SagaRegistrationOrderSaga::class)
        ->first();

    expect($row)->not->toBeNull()
        ->and($row?->status)->toBe(SagaLifecycleStore::STATUS_FAILED)
        ->and($row?->failure_message)->toBe('Temporal workflow execution is unconfigured.');
});

it('records launch failures durably instead of dropping them', function (): void {
    app(SagaRegistry::class)->register(SagaRegistrationRefundSaga::class, SagaRegistrationOrderPlaced::class);
    $driver = new SagaRegistrationRecordingDriver('temporal frontend unavailable');
    app()->instance(TemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-sagas',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    app()->forgetInstance(PersistedEventSagaStarter::class);
    app()->forgetInstance(EventStore::class);

    $orderId = sagaRegistrationAggregateId();
    $event = new SagaRegistrationOrderPlaced($orderId);

    expect(fn () => app(EventStore::class)->append($event, 'orders', $orderId, 0))
        ->toThrow(RuntimeException::class, 'temporal frontend unavailable');

    $rows = DB::table(PersistedEventSagaStarter::TABLE)
        ->where('event_id', $event->eventId)
        ->orderBy('workflow_class')
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->status)->toBe(SagaLifecycleStore::STATUS_FAILED)
        ->and($rows[1]->status)->toBe(SagaLifecycleStore::STATUS_FAILED)
        ->and($rows[0]->failure_message)->toContain('temporal frontend unavailable')
        ->and($rows[1]->failure_message)->toContain('temporal frontend unavailable');
});
