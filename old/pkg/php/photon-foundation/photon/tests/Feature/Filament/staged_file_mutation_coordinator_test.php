<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Files\PendingStagedFileUpload;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\StagedFileMutationCoordinator;
use Init\Photon\VersionedState\Files\TwoPhaseUploadRequest;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Temporal\StartedWorkflow;
use Init\Photon\VersionedState\Temporal\TemporalDriver;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class RecordingTemporalDriver implements TemporalDriver
{
    /** @var list<array{workflowId: string, workflowClass: string, taskQueue: string, searchAttributes: array<string, scalar|null>, memo: array<string, scalar|null>, args: list<mixed>}> */
    public array $starts = [];

    /** @var list<string> */
    public array $attemptedWorkflowIds = [];

    /** @var array<string, StartedWorkflow> */
    private array $startedByWorkflowId = [];

    public function startWorkflow(
        string $workflowId,
        string $workflowClass,
        string $taskQueue,
        array $searchAttributes,
        array $memo,
        array $args,
    ): StartedWorkflow {
        $this->attemptedWorkflowIds[] = $workflowId;

        if (isset($this->startedByWorkflowId[$workflowId])) {
            return $this->startedByWorkflowId[$workflowId];
        }

        $this->starts[] = [
            'workflowId' => $workflowId,
            'workflowClass' => $workflowClass,
            'taskQueue' => $taskQueue,
            'searchAttributes' => $searchAttributes,
            'memo' => $memo,
            'args' => $args,
        ];

        return $this->startedByWorkflowId[$workflowId] = new StartedWorkflow(
            $workflowClass,
            $workflowId,
            'run-'.count($this->starts),
            $taskQueue,
        );
    }

    public function ping(): void {}

    public function supportsAdvancedVisibility(): bool
    {
        return false;
    }
}

final class StagedMutationCommand extends Command
{
    /**
     * @param  array<int, PermanentBlobReference|StagedBlobReference>  $gallery
     */
    public function __construct(
        public string $id,
        public StagedBlobReference|PermanentBlobReference|null $heroImage = null,
        public array $gallery = [],
    ) {}
}

final class RecordingCommandHandler
{
    public ?StagedMutationCommand $lastCommand = null;

    public ?Throwable $exception = null;

    public function handle(StagedMutationCommand $command): string
    {
        $this->lastCommand = $command;

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return 'ok';
    }
}

final class StagedMutationProjection extends Model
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

final class StagedMutationResource extends EventSourcedResource
{
    public static function getModel(): string
    {
        return StagedMutationProjection::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new StagedMutationCommand(
            id: $newId,
            heroImage: $data['hero_image'] ?? null,
            gallery: $data['gallery'] ?? [],
        );
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new StagedMutationCommand(
            id: (string) $record->getKey(),
            heroImage: $data['hero_image'] ?? null,
            gallery: $data['gallery'] ?? [],
        );
    }

    public static function commandForDelete(Model $record): Command
    {
        return new StagedMutationCommand((string) $record->getKey());
    }

    public static function fileUploadAggregateType(): string
    {
        return 'publication';
    }
}

final class StagedMutationPage
{
    use DispatchesEventSourcedMutations;

    public static function getResource(): string
    {
        return StagedMutationResource::class;
    }

    public function create(array $data): Model
    {
        return $this->handleRecordCreation($data);
    }

    public function update(Model $record, array $data): Model
    {
        return $this->handleRecordUpdate($record, $data);
    }
}

beforeEach(function (): void {
    $driver = new RecordingTemporalDriver;
    $client = new WorkflowClient($driver, [
        'address' => 'temporal.example.test:7233',
        'task_queue' => 'photon-files',
        'search_attributes_enabled' => false,
        'reconnect' => [
            'max_attempts' => 1,
            'base_delay_ms' => 0,
        ],
    ]);

    app()->instance(RecordingTemporalDriver::class, $driver);
    app()->instance(WorkflowClient::class, $client);
    app()->instance(StagedFileMutationCoordinator::class, new StagedFileMutationCoordinator($client));

    $handler = new RecordingCommandHandler;
    app(CommandBus::class)->register(StagedMutationCommand::class, RecordingCommandHandler::class);
    app()->instance(RecordingCommandHandler::class, $handler);

    StagedMutationProjection::$queryMock = null;
});

afterEach(function (): void {
    StagedMutationProjection::$queryMock = null;
});

it('finalizes only staged references after a successful create mutation', function (): void {
    $page = new StagedMutationPage;
    $staged = new StagedBlobReference('staging/publication/hero.png', 'hero.png', 'image/png', 42, 'abc');
    $permanent = PermanentBlobReference::fromStoredKey('permanent/publication/pub-1/1/gallery.png');
    $record = new StagedMutationProjection(['id' => 'pub-1', 'version' => 1]);

    $query = Mockery::mock();
    $query->shouldReceive('find')->once()->andReturn($record);
    StagedMutationProjection::$queryMock = $query;

    $result = $page->create([
        'hero_image' => $staged,
        'gallery' => [$permanent],
    ]);

    $handler = app(RecordingCommandHandler::class);
    $driver = app(RecordingTemporalDriver::class);
    /** @var TwoPhaseUploadRequest $request */
    $request = $driver->starts[0]['args'][1];

    expect($result)->toBe($record)
        ->and($handler->lastCommand?->heroImage)->toBe($staged)
        ->and($handler->lastCommand?->gallery)->toBe([$permanent])
        ->and($driver->starts)->toHaveCount(1)
        ->and($driver->starts[0]['workflowClass'])->toBe(TwoPhaseUploadWorkflow::class)
        ->and($driver->starts[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($request)->toBeInstanceOf(TwoPhaseUploadRequest::class)
        ->and($request->operation)->toBe('finalize')
        ->and($request->aggregateType)->toBe('publication')
        ->and($request->field)->toBe('hero_image')
        ->and($request->stagedBlob)->toBe($staged);
});

it('cleans up staged references and rethrows when the command fails', function (): void {
    $page = new StagedMutationPage;
    $staged = new StagedBlobReference('staging/publication/hero.png', 'hero.png', 'image/png', 42, 'abc');
    $handler = app(RecordingCommandHandler::class);
    $handler->exception = new RuntimeException('command failed after upload');

    expect(fn () => $page->create([
        'hero_image' => $staged,
    ]))->toThrow(RuntimeException::class, 'command failed after upload');

    $driver = app(RecordingTemporalDriver::class);
    /** @var TwoPhaseUploadRequest $request */
    $request = $driver->starts[0]['args'][1];

    expect($driver->starts)->toHaveCount(1)
        ->and($driver->starts[0]['workflowClass'])->toBe(TwoPhaseUploadWorkflow::class)
        ->and($driver->starts[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($request->operation)->toBe('cleanup')
        ->and($request->aggregateType)->toBe('publication')
        ->and($request->field)->toBe('hero_image')
        ->and($request->stagedBlob)->toBe($staged);
});

it('finalizes only newly staged blobs during updates with mixed file references', function (): void {
    $page = new StagedMutationPage;
    $existing = new StagedMutationProjection(['id' => 'pub-1', 'version' => 1]);
    $updated = new StagedMutationProjection(['id' => 'pub-1', 'version' => 2]);
    $permanent = PermanentBlobReference::fromStoredKey('permanent/publication/pub-1/1/hero.png');
    $staged = new StagedBlobReference('staging/publication/gallery-2.png', 'gallery-2.png', 'image/png', 84, 'def');

    $query = Mockery::mock();
    $query->shouldReceive('find')->once()->andReturn($updated);
    StagedMutationProjection::$queryMock = $query;

    $result = $page->update($existing, [
        'hero_image' => $permanent,
        'gallery' => [$permanent, $staged],
    ]);

    $handler = app(RecordingCommandHandler::class);
    $driver = app(RecordingTemporalDriver::class);
    /** @var TwoPhaseUploadRequest $request */
    $request = $driver->starts[0]['args'][1];

    expect($result)->toBe($updated)
        ->and($handler->lastCommand?->heroImage)->toBe($permanent)
        ->and($handler->lastCommand?->gallery)->toBe([$permanent, $staged])
        ->and($driver->starts)->toHaveCount(1)
        ->and($driver->starts[0]['workflowClass'])->toBe(TwoPhaseUploadWorkflow::class)
        ->and($driver->starts[0]['args'][0])->toBeInstanceOf(WorkflowContext::class)
        ->and($request->operation)->toBe('finalize')
        ->and($request->aggregateVersion)->toBe(2)
        ->and($request->field)->toBe('gallery.1')
        ->and($request->stagedBlob)->toBe($staged);
});

it('reuses the same Temporal workflow id when the same staged upload finalize dispatch is retried', function (): void {
    $driver = app(RecordingTemporalDriver::class);
    $coordinator = app(StagedFileMutationCoordinator::class);
    $rootContext = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: 'Admin:user-1|Casey');
    $upload = new PendingStagedFileUpload(
        'hero_image',
        new StagedBlobReference('staging/publication/hero.png', 'hero.png', 'image/png', 42, 'abc'),
    );

    $coordinator->finalize(StagedMutationResource::class, $rootContext, 'pub-1', 7, [$upload]);
    $coordinator->finalize(StagedMutationResource::class, $rootContext, 'pub-1', 7, [$upload]);

    /** @var WorkflowContext $workflowContext */
    $workflowContext = $driver->starts[0]['args'][0];

    expect($driver->attemptedWorkflowIds)->toHaveCount(2)
        ->and($driver->starts)->toHaveCount(1)
        ->and($workflowContext->commandId)->not->toBe($rootContext->commandId)
        ->and($driver->attemptedWorkflowIds[0])->toBe('command:'.$workflowContext->commandId)
        ->and($driver->attemptedWorkflowIds[1])->toBe('command:'.$workflowContext->commandId);
});

it('derives distinct child workflow ids for different staged uploads under one ambient command', function (): void {
    $driver = app(RecordingTemporalDriver::class);
    $coordinator = app(StagedFileMutationCoordinator::class);
    $rootContext = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: 'Admin:user-2|Casey');

    $coordinator->finalize(StagedMutationResource::class, $rootContext, 'pub-2', 11, [
        new PendingStagedFileUpload(
            'hero_image',
            new StagedBlobReference('staging/publication/hero.png', 'hero.png', 'image/png', 42, 'abc'),
        ),
        new PendingStagedFileUpload(
            'gallery.0',
            new StagedBlobReference('staging/publication/gallery.png', 'gallery.png', 'image/png', 84, 'def'),
        ),
    ]);

    /** @var WorkflowContext $firstContext */
    $firstContext = $driver->starts[0]['args'][0];
    /** @var WorkflowContext $secondContext */
    $secondContext = $driver->starts[1]['args'][0];

    expect($driver->starts)->toHaveCount(2)
        ->and($driver->attemptedWorkflowIds)->toHaveCount(2)
        ->and(array_unique($driver->attemptedWorkflowIds))->toHaveCount(2)
        ->and($firstContext->commandId)->not->toBe($rootContext->commandId)
        ->and($secondContext->commandId)->not->toBe($rootContext->commandId)
        ->and($firstContext->commandId)->not->toBe($secondContext->commandId)
        ->and($driver->attemptedWorkflowIds)->toBe([
            'command:'.$firstContext->commandId,
            'command:'.$secondContext->commandId,
        ]);
});
