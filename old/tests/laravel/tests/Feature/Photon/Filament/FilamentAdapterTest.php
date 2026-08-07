<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\Filament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\CausationContext;
use Mockery;
use Illuminate\Support\Str;

// --- Fixtures ---

class FilamentAdapterTestModel extends Model {
    protected $guarded = [];
    public $incrementing = false;
    protected $keyType = 'string';
    
    public static $queryMock;
    
    public static function query()
    {
        return self::$queryMock ?? parent::query();
    }
}

class FilamentAdapterTestCommand extends Command {
    public function __construct(public string $id) {}
}

class FilamentAdapterTestResource extends EventSourcedResource
{
    public static function getModel(): string
    {
        return FilamentAdapterTestModel::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new FilamentAdapterTestCommand((string) $newId);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new FilamentAdapterTestCommand((string) ($record->aggregate_id ?? $record->id));
    }

    public static function commandForDelete(Model $record): Command
    {
        return new FilamentAdapterTestCommand((string) ($record->aggregate_id ?? $record->id));
    }
}

class FilamentAdapterTestPage {
    use DispatchesEventSourcedMutations;
    public static function getResource(): string { return FilamentAdapterTestResource::class; }
    
    // Expose protected methods for testing
    public function testHandleRecordCreation(array $data): Model
    {
        return $this->handleRecordCreation($data);
    }

    public function testHandleRecordUpdate(Model $record, array $data): Model
    {
        return $this->handleRecordUpdate($record, $data);
    }

    public function testHandleRecordDeletion(Model $record): void
    {
        $this->handleRecordDeletion($record);
    }

    public function testDeleteRecord(): void
    {
        $this->deleteRecord();
    }
    
    protected Model $record;
    public function setRecord(Model $record) { $this->record = $record; }
    public function getRecord(): Model { return $this->record; }
    protected function afterDelete(): void {}
}

// --- Tests ---

it('deleteRecord override routes through command bus', function () {
    $record = new FilamentAdapterTestModel(['id' => 'deleted-via-override-id']);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public static bool $handled = false;
        public function handle(FilamentAdapterTestCommand $command) {
            self::$handled = true;
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->andReturn(null);
    FilamentAdapterTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterTestPage();
    $page->setRecord($record);
    $page->testDeleteRecord();
    
    expect($handler::$handled)->toBeTrue();

    FilamentAdapterTestModel::$queryMock = null;
});

it('resolves actor from auth correctly using Type:ID|Label convention', function () {
    $user = Mockery::mock(Model::class);
    $user->shouldReceive('getAuthIdentifier')->andReturn('user-123');
    $user->shouldReceive('offsetExists')->with('name')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('name')->andReturn('Jane Doe');
    $user->shouldReceive('offsetExists')->with('id')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('id')->andReturn('user-123');
    
    Auth::shouldReceive('user')->andReturn($user);

    $actor = ActorFromAuth::resolve();
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);
    
    expect($decoded['id'] ?? null)->toBe('user-123')
        ->and($decoded['label'] ?? null)->toBe('Jane Doe');
});

it('resolves system actor when not authenticated', function () {
    Auth::shouldReceive('user')->andReturn(null);

    $actor = ActorFromAuth::resolve();
    
    expect($actor)->toBe('System');
});

it('resolves system actor when user is not an object', function () {
    $actor = ActorFromAuth::standardize(['not' => 'an object']);
    
    expect($actor)->toBe('System');
});

it('DispatchCommand::run preserves actor and correlation in WorkflowContext', function () {
    $command = new FilamentAdapterTestCommand('test-id');
    
    $bus = app(CommandBus::class);
    
    $handler = new class {
        public static ?string $actor = null;
        public static ?string $correlation = null;
        public function handle(FilamentAdapterTestCommand $command) {
            /** @var CausationContext $causation */
            $causation = app(CausationContext::class);
            self::$actor = $causation->currentActor();
            self::$correlation = $causation->currentCorrelationId();
            return 'dispatched';
        }
    };
    
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    Auth::shouldReceive('user')->andReturn(null); // System actor

    $result = DispatchCommand::run($command);
    
    expect($result)->toBe('dispatched');
    expect($handler::$actor)->toBe('System');
    expect($handler::$correlation)->not->toBeNull();
    expect(WorkflowContext::current())->toBeNull();
});

it('trait handleRecordCreation routes through command bus and calls findOrFail on projection', function () {
    $data = ['some' => 'data'];
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterTestCommand $command) {
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $expectedModel = new FilamentAdapterTestModel(['id' => 'new-id']);
    
    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn($expectedModel);
    FilamentAdapterTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterTestPage();
    $result = $page->testHandleRecordCreation($data);
    
    expect($result)->toBe($expectedModel);
    
    FilamentAdapterTestModel::$queryMock = null;
});

it('handleRecordCreation returns the first available projection when no event token is recorded', function () {
    $data = ['some' => 'data'];
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterTestCommand $command) {
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $expectedModel = new FilamentAdapterTestModel(['id' => 'new-id']);
    
    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn($expectedModel);
    
    FilamentAdapterTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterTestPage();
    $result = $page->testHandleRecordCreation($data);
    
    expect($result)->toBe($expectedModel);
    
    FilamentAdapterTestModel::$queryMock = null;
});

it('handleRecordUpdate routes through command bus and calls refresh on record', function () {
    $record = new FilamentAdapterTestModel(['id' => 'existing-id', 'version' => 1]);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterTestCommand $command) {
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $updatedRecord = new FilamentAdapterTestModel(['id' => 'existing-id', 'version' => 2]);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->with('existing-id')->andReturn($updatedRecord);
    FilamentAdapterTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterTestPage();
    $result = $page->testHandleRecordUpdate($record, []);
    
    expect($result->version)->toBe(2);
    expect($result->id)->toBe('existing-id');

    FilamentAdapterTestModel::$queryMock = null;
});

it('handleRecordDeletion routes through command bus', function () {
    $record = new FilamentAdapterTestModel(['id' => 'deleted-id']);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public static bool $handled = false;
        public function handle(FilamentAdapterTestCommand $command) {
            self::$handled = true;
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->andReturn(null);
    FilamentAdapterTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterTestPage();
    $page->testHandleRecordDeletion($record);
    
    expect($handler::$handled)->toBeTrue();

    FilamentAdapterTestModel::$queryMock = null;
});
