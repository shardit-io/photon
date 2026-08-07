<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\BulkOperationCommand;
use Init\Photon\VersionedState\Operations\BulkOperationExecutor;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildBatchResult;
use Init\Photon\VersionedState\Rebuild\RebuildDefinition;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class BlueGreenOrderPlaced extends Event
{
    public function __construct(
        public readonly string $orderId,
        public readonly string $title,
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

final class BlueGreenReplaySaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, mixed ...$args): \Generator
    {
        if (false) {
            yield $context;
        }
    }
}

final class BlueGreenTemporalDriver implements TemporalDriver
{
    /** @var list<array{workflowId:string,workflow:string,args:list<mixed>}> */
    public array $starts = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(string $workflowId, string $workflowClass, string $taskQueue, array $searchAttributes, array $memo, array $args): StartedWorkflow
    {
        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->starts[] = [
            'workflowId' => $workflowId,
            'workflow' => $workflowClass,
            'args' => $args,
        ];

        $count = count($this->starts);

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow($workflowClass, $workflowId, 'run-'.$count, $taskQueue);
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return true;
    }
}

final class BlueGreenBulkItemCommand extends Command
{
    public function __construct(
        public readonly string $itemId,
    ) {
        parent::__construct();
    }
}

final class BlueGreenBulkItemHandler
{
    /** @var list<string> */
    public static array $handled = [];

    public function handle(BlueGreenBulkItemCommand $command): void
    {
        self::$handled[] = $command->itemId;
    }
}

final class BlueGreenBulkCommand extends BulkOperationCommand
{
    public function operationKind(): string
    {
        return 'bulk.blue-green';
    }

    public function reversibility(): Reversibility
    {
        return Reversibility::Irreversible;
    }

    public function operationParameters(): array
    {
        return ['batch' => 'blue-green'];
    }

    public function items(): iterable
    {
        return ['item-a'];
    }

    public function itemKey(mixed $item): string
    {
        return (string) $item;
    }

    public function commandForItem(mixed $item): Command
    {
        return new BlueGreenBulkItemCommand((string) $item);
    }
}

final class BlueGreenRebuildDefinition implements RebuildDefinition
{
    public function __construct(
        private readonly string $projectionType = 'blue-green-orders',
    ) {}

    public function type(): string
    {
        return $this->projectionType;
    }

    public function sourceTarget(): string
    {
        return 'v1';
    }

    public function supportedTargets(): array
    {
        return ['v2'];
    }

    public function currentLiveTarget(): string
    {
        return (string) (DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', $this->projectionType)
            ->value('live_target') ?? 'v1');
    }

    public function prepare(string $target): void
    {
        DB::table($this->tableFor($target))->delete();
    }

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return $this->replayInto($target, $afterAppendOrder);
    }

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return $this->replayInto($target, $afterAppendOrder);
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        return [];
    }

    private function replayInto(string $target, ?int $afterAppendOrder): RebuildBatchResult
    {
        $head = DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'blue_green_order')
            ->orderByDesc('append_order')
            ->first(['append_order', 'recorded_at']);

        if ($head === null) {
            return new RebuildBatchResult(null, null, null, null, processedEvents: 0, caughtUp: true);
        }

        $rows = DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'blue_green_order')
            ->when($afterAppendOrder !== null, fn ($query) => $query->where('append_order', '>', $afterAppendOrder))
            ->orderBy('append_order')
            ->get(['aggregate_id', 'append_order', 'payload', 'recorded_at']);

        $processed = 0;
        $appliedAppendOrder = $afterAppendOrder;
        $appliedRecordedAt = $afterAppendOrder === null ? null : $this->timestampForAppendOrder($afterAppendOrder);

        app(ReplayContext::class)->replaying(function () use ($rows, $target, &$processed, &$appliedAppendOrder, &$appliedRecordedAt): void {
            foreach ($rows as $row) {
                /** @var array<string, mixed> $payload */
                $payload = json_decode((string) $row->payload, true, flags: JSON_THROW_ON_ERROR);

                DB::table($this->tableFor($target))->updateOrInsert(
                    ['id' => (string) $row->aggregate_id],
                    [
                        'title' => (string) ($payload['title'] ?? ''),
                        'source_append_order' => (int) $row->append_order,
                        'updated_at' => (string) $row->recorded_at,
                    ],
                );

                $processed++;
                $appliedAppendOrder = (int) $row->append_order;
                $appliedRecordedAt = new \DateTimeImmutable((string) $row->recorded_at, new \DateTimeZone('UTC'));
            }
        });

        return new RebuildBatchResult(
            sourceHeadAppendOrder: (int) $head->append_order,
            sourceHeadRecordedAt: new \DateTimeImmutable((string) $head->recorded_at, new \DateTimeZone('UTC')),
            appliedAppendOrder: $appliedAppendOrder,
            appliedRecordedAt: $appliedRecordedAt,
            processedEvents: $processed,
            caughtUp: (($appliedAppendOrder ?? 0) >= (int) $head->append_order),
        );
    }

    private function tableFor(string $target): string
    {
        return match ($target) {
            'v1' => 'blue_green_orders_v1',
            'v2' => 'blue_green_orders_v2',
            default => throw new \LogicException(sprintf('Unknown target [%s].', $target)),
        };
    }

    private function timestampForAppendOrder(int $appendOrder): ?\DateTimeImmutable
    {
        $recordedAt = DB::table(EventStore::TABLE)
            ->where('append_order', $appendOrder)
            ->value('recorded_at');

        return is_string($recordedAt)
            ? new \DateTimeImmutable($recordedAt, new \DateTimeZone('UTC'))
            : null;
    }
}

beforeEach(function (): void {
    Schema::create('blue_green_orders_v1', function ($table): void {
        $table->string('id')->primary();
        $table->string('title');
        $table->unsignedBigInteger('source_append_order');
        $table->timestamp('updated_at', 6);
    });

    Schema::create('blue_green_orders_v2', function ($table): void {
        $table->string('id')->primary();
        $table->string('title');
        $table->unsignedBigInteger('source_append_order');
        $table->timestamp('updated_at', 6);
    });

    BlueGreenBulkItemHandler::$handled = [];

    $driver = new BlueGreenTemporalDriver;
    $this->app->instance(TemporalDriver::class, $driver);
    $this->app->instance(WorkflowClient::class, new WorkflowClient($driver, [
        'address' => 'temporal:7233',
        'namespace' => 'default',
        'task_queue' => 'photon-rebuild',
        'search_attributes_enabled' => true,
        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
    ]));
    $this->app->forgetInstance(\Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter::class);
    $this->app->forgetInstance(EventStore::class);

    app(EventStore::class);
    app(CommandBus::class)->register(BlueGreenBulkItemCommand::class, BlueGreenBulkItemHandler::class);
    app(\Init\Photon\VersionedState\EventTypeRegistry::class)->register(BlueGreenOrderPlaced::class);
    app(SagaRegistry::class)->register(BlueGreenReplaySaga::class, BlueGreenOrderPlaced::class);
    app(RebuildRegistry::class)->register(new BlueGreenRebuildDefinition);
});

it('replays and catches up a blue-green projection without duplicating saga starts', function (): void {
    $store = app(EventStore::class);
    $driver = app(TemporalDriver::class);
    $definition = app(RebuildRegistry::class)->for('blue-green-orders');
    $order1 = (string) Str::uuid7();
    $order2 = (string) Str::uuid7();
    $order3 = (string) Str::uuid7();

    expect($driver)->toBeInstanceOf(BlueGreenTemporalDriver::class);
    expect($definition)->toBeInstanceOf(BlueGreenRebuildDefinition::class);

    $store->append(
        new BlueGreenOrderPlaced($order1, 'First order'),
        'blue_green_order',
        $order1,
        0,
    );
    $store->append(
        new BlueGreenOrderPlaced($order2, 'Second order'),
        'blue_green_order',
        $order2,
        0,
    );

    expect(DB::table('photon_saga_starts')->count())->toBe(2)
        ->and(count($driver->starts))->toBe(2);

    $definition->prepare('v2');
    $backfill = $definition->backfill('v2');

    expect(DB::table('blue_green_orders_v2')->count())->toBe(2)
        ->and($backfill->caughtUp)->toBeTrue()
        ->and(DB::table('photon_saga_starts')->count())->toBe(2)
        ->and(count($driver->starts))->toBe(2);

    $store->append(
        new BlueGreenOrderPlaced($order3, 'Third order'),
        'blue_green_order',
        $order3,
        0,
    );

    expect(DB::table('photon_saga_starts')->count())->toBe(3)
        ->and(count($driver->starts))->toBe(3);

    $catchUp = $definition->catchUp('v2', $backfill->appliedAppendOrder);

    expect(DB::table('blue_green_orders_v2')->count())->toBe(3)
        ->and($catchUp->caughtUp)->toBeTrue()
        ->and(DB::table('blue_green_orders_v2')->where('id', $order3)->value('title'))->toBe('Third order')
        ->and(DB::table('photon_saga_starts')->count())->toBe(3)
        ->and(count($driver->starts))->toBe(3)
        ->and(count(array_unique(array_column($driver->starts, 'workflowId'))))->toBe(3);
});
