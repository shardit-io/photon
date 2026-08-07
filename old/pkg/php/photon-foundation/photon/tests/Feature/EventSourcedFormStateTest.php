<?php

declare(strict_types=1);

namespace Tests\Feature;

use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Mockery;
use Tests\Support\IsolatedEventSourcedFormStateTestCase;

class EventSourcedFormStateTestModel extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    public static mixed $queryMock = null;

    public static function query()
    {
        return self::$queryMock ?? parent::query();
    }
}

class EventSourcedFormStateTestCommand extends Command
{
    public function __construct(
        public string $id,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}

class EventSourcedFormStateTestResource extends EventSourcedResource
{
    public static ?EventSourcedFormStateTestCommand $lastUpdateCommand = null;

    public static function getModel(): string
    {
        return EventSourcedFormStateTestModel::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new EventSourcedFormStateTestCommand($newId, $data['expected_aggregate_version'] ?? 0);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        $command = new EventSourcedFormStateTestCommand(
            (string) $record->getKey(),
            isset($data['expected_aggregate_version']) ? (int) $data['expected_aggregate_version'] : null,
        );

        self::$lastUpdateCommand = $command;

        return $command;
    }

    public static function commandForDelete(Model $record): Command
    {
        return new EventSourcedFormStateTestCommand((string) $record->getKey(), (int) ($record->version ?? 0));
    }
}

class EventSourcedFormStateTestPage
{
    use DispatchesEventSourcedMutations;

    public ?ConcurrencyException $capturedConflict = null;

    /** @var array<string, mixed> */
    public array $capturedConflictData = [];

    public static function getResource(): string
    {
        return EventSourcedFormStateTestResource::class;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function preserveVersion(Model $record, array $data = []): array
    {
        return $this->eventSourcedFormState()->mergeExpectedAggregateVersion(
            $this,
            $record,
            $data,
            metadata: $this->eventSourcedFormStateMetadata($record, $data),
        );
    }

    public function refreshVersion(Model $record): int
    {
        return $this->reloadExpectedAggregateVersion($record);
    }

    /**
     * @return array<string, mixed>
     */
    public function currentMetadata(): array
    {
        return $this->currentEventSourcedFormStateMetadata();
    }

    public function expectedVersion(): ?int
    {
        return $this->currentExpectedAggregateVersion();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Model $record, array $data): Model
    {
        return $this->handleRecordUpdate($record, $data);
    }

    protected function eventSourcedFormStateMetadata(Model $record, array $data = []): array
    {
        return ['baseline_event_id' => 'event-'.$record->getKey()];
    }

    protected function onEventSourcedConflict(Model $record, array $submittedData, ConcurrencyException $exception): void
    {
        $this->capturedConflict = $exception;
        $this->capturedConflictData = $submittedData;
    }
}

class EventSourcedFormStateTest extends IsolatedEventSourcedFormStateTestCase
{
    protected function tearDown(): void
    {
        EventSourcedFormStateTestModel::$queryMock = null;
        EventSourcedFormStateTestResource::$lastUpdateCommand = null;

        parent::tearDown();
    }

    public function test_captures_expected_aggregate_version_on_first_load_and_preserves_it_across_later_reloads(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);

        $firstRecord = new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 3, 'current_aggregate_version' => 5]);
        $secondRecord = new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 8, 'current_aggregate_version' => 9]);

        $firstData = $page->preserveVersion($firstRecord, ['expected_aggregate_version' => 3]);
        $secondData = $page->preserveVersion($secondRecord, ['expected_aggregate_version' => 8]);

        $this->assertSame(5, $firstData['expected_aggregate_version']);
        $this->assertSame(5, $secondData['expected_aggregate_version']);
        $this->assertSame(5, $page->expectedVersion());
        $this->assertSame(5, $state->expectedAggregateVersion($page));
    }

    public function test_reloads_the_stored_expected_aggregate_version_only_when_explicitly_requested(): void
    {
        $page = new EventSourcedFormStateTestPage;

        $page->preserveVersion(new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 2, 'current_aggregate_version' => 4]));
        $reloaded = $page->refreshVersion(new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 9, 'current_aggregate_version' => 12]));

        $this->assertSame(12, $reloaded);
        $this->assertSame(12, $page->expectedVersion());
        $this->assertSame(['baseline_event_id' => 'event-post-1'], $page->currentMetadata());
    }

    public function test_selects_the_draft_counter_when_the_version_context_is_draft(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel([
            'id' => 'post-1',
            'current_aggregate_version' => 4,
            'draft_aggregate_version' => 9,
        ]);

        $captured = $state->captureExpectedAggregateVersion($page, $record, metadata: [
            'version_context' => 'draft',
        ]);

        $this->assertSame(9, $captured);
        $this->assertSame(9, $state->expectedAggregateVersion($page));
    }

    public function test_selects_the_current_counter_when_the_version_context_is_current(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel([
            'id' => 'post-1',
            'current_aggregate_version' => 7,
            'draft_aggregate_version' => 11,
        ]);

        $captured = $state->captureExpectedAggregateVersion($page, $record, metadata: [
            'version_context' => 'current',
        ]);

        $this->assertSame(7, $captured);
        $this->assertSame(7, $state->expectedAggregateVersion($page));
    }

    public function test_release_context_requires_an_explicit_expected_version_in_metadata(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel([
            'id' => 'post-1',
            'current_aggregate_version' => 7,
            'draft_aggregate_version' => 11,
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Release version context requires explicit expected_aggregate_version metadata.');

        $state->captureExpectedAggregateVersion($page, $record, metadata: [
            'version_context' => 'release',
        ]);
    }

    public function test_uses_the_metadata_expected_version_for_release_context_without_falling_back_to_projection_columns(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel([
            'id' => 'post-1',
            'current_aggregate_version' => 5,
            'draft_aggregate_version' => 8,
            'release_aggregate_version' => 99,
        ]);

        $captured = $state->captureExpectedAggregateVersion($page, $record, metadata: [
            'version_context' => 'release',
            'expected_aggregate_version' => 3,
        ]);

        $this->assertSame(3, $captured);
        $this->assertSame(3, $state->expectedAggregateVersion($page));
    }

    public function test_uses_the_original_expected_aggregate_version_when_saving_after_tab_style_navigation(): void
    {
        $bus = app(CommandBus::class);
        $handler = new class
        {
            public function handle(EventSourcedFormStateTestCommand $command): string
            {
                return 'ok';
            }
        };
        $bus->register(EventSourcedFormStateTestCommand::class, $handler::class);
        app()->instance($handler::class, $handler);

        $page = new EventSourcedFormStateTestPage;
        $page->preserveVersion(new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 4, 'current_aggregate_version' => 6]));

        $queryMock = Mockery::mock();
        $queryMock->shouldReceive('find')->with('post-1')->once()->andReturn(
            new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 12])
        );
        EventSourcedFormStateTestModel::$queryMock = $queryMock;

        $result = $page->update(
            new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 11]),
            ['title' => 'Edited', 'expected_aggregate_version' => 11],
        );

        $this->assertSame(12, $result->version);
        $this->assertNotNull(EventSourcedFormStateTestResource::$lastUpdateCommand);
        $this->assertSame(6, EventSourcedFormStateTestResource::$lastUpdateCommand?->expectedAggregateVersion);
        $this->assertSame(6, $page->expectedVersion());
        $this->assertSame(['baseline_event_id' => 'event-post-1'], $page->currentMetadata());
    }

    public function test_can_store_and_name_relation_manager_scopes_without_overwriting_the_default_scope(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 7]);
        $relationScope = $state->scopeForRelationManager($record, 'comments');

        $state->storeExpectedAggregateVersion($page, $record, 4);
        $stored = $state->storeExpectedAggregateVersion($page, $record, 11, $relationScope);

        $this->assertSame('relation:post-1:comments', $relationScope);
        $this->assertSame(11, $stored);
        $this->assertSame(4, $state->expectedAggregateVersion($page));
        $this->assertSame(11, $state->expectedAggregateVersion($page, $relationScope));
    }

    public function test_clears_a_stale_last_recorded_event_id_when_a_noop_dispatch_reports_no_token(): void
    {
        $page = new EventSourcedFormStateTestPage;
        $state = app(EventSourcedFormState::class);
        $record = new EventSourcedFormStateTestModel(['id' => 'post-1', 'current_aggregate_version' => 4]);

        $state->storeExpectedAggregateVersion($page, $record, 4, metadata: ['baseline_event_id' => 'event-post-1']);
        $state->storeLastRecordedEventId($page, $record, 'event-123');

        $this->assertSame('event-123', $state->lastRecordedEventId($page));

        $state->storeLastRecordedEventId($page, $record, null);

        $this->assertNull($state->lastRecordedEventId($page));
        $this->assertSame(['baseline_event_id' => 'event-post-1'], $state->metadata($page));
    }

    public function test_handles_concurrency_through_the_shared_hook_and_cleans_up_staged_uploads(): void
    {
        $bus = app(CommandBus::class);
        $handler = new class
        {
            public function handle(EventSourcedFormStateTestCommand $command): string
            {
                throw new ConcurrencyException('test', $command->id, $command->expectedAggregateVersion, ($command->expectedAggregateVersion ?? 0) + 1);
            }
        };
        $bus->register(EventSourcedFormStateTestCommand::class, $handler::class);
        app()->instance($handler::class, $handler);

        $driver = Mockery::mock(TemporalDriver::class);
        $driver->shouldReceive('startWorkflow')
            ->once()
            ->withArgs(static function (
                string $workflowId,
                string $workflowClass,
                string $taskQueue,
                array $searchAttributes,
                array $memo,
                array $args,
            ): bool {
                return $workflowClass === TwoPhaseUploadWorkflow::class
                    && ($args[0] ?? null) instanceof WorkflowContext
                    && ($args[1]->operation ?? null) === 'cleanup'
                    && ($args[1]->field ?? null) === 'preview_image';
            })
            ->andReturn(new StartedWorkflow(TwoPhaseUploadWorkflow::class, 'workflow-1', 'run-1', 'default'));
        $driver->shouldNotReceive('ping');
        $driver->shouldReceive('supportsAdvancedVisibility')->andReturnFalse();

        app()->instance(
            StagedFileMutationCoordinator::class,
            new StagedFileMutationCoordinator(
                new WorkflowClient(
                    $driver,
                    [
                        'address' => 'temporal:7233',
                        'namespace' => 'default',
                        'task_queue' => 'default',
                        'search_attributes_enabled' => false,
                        'reconnect' => ['max_attempts' => 1, 'base_delay_ms' => 0],
                    ],
                ),
            ),
        );

        $page = new EventSourcedFormStateTestPage;
        $page->preserveVersion(new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 4, 'current_aggregate_version' => 6]));

        $this->expectException(Halt::class);

        try {
            $page->update(
                new EventSourcedFormStateTestModel(['id' => 'post-1', 'version' => 6, 'current_aggregate_version' => 6]),
                [
                    'title' => 'Conflicting edit',
                    'preview_image' => BlobReferenceCodec::encode(
                        new StagedBlobReference('staging/publication/conflict.png', 'conflict.png', 'image/png', 42, 'checksum'),
                    ),
                ],
            );
        } finally {
            $this->assertInstanceOf(ConcurrencyException::class, $page->capturedConflict);
            $this->assertSame(6, $page->capturedConflict?->expectedVersion);
            $this->assertSame('Conflicting edit', $page->capturedConflictData['title'] ?? null);
            $this->assertArrayNotHasKey('preview_image', $page->capturedConflictData);
        }
    }
}
