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
use Illuminate\Database\Eloquent\ModelNotFoundException;

// --- Fixtures ---

class FilamentAdapterEdgeTestModel extends Model {
    protected $guarded = [];
    public static $queryMock;
    public static function query() { return self::$queryMock ?? parent::query(); }
    public function refresh() { 
        if (isset(self::$shouldFailRefresh) && self::$shouldFailRefresh) {
            throw new ModelNotFoundException("Record deleted before refresh");
        }
        return parent::refresh(); 
    }
    public static bool $shouldFailRefresh = false;
}

class FilamentAdapterEdgeTestCommand extends Command {
    public function __construct(public string $id) {}
}

class FilamentAdapterEdgeTestResource extends EventSourcedResource
{
    public static function getModel(): string { return FilamentAdapterEdgeTestModel::class; }
    public static function commandForCreate(array $data, string $newId): Command {
        return new FilamentAdapterEdgeTestCommand((string) $newId);
    }
    public static function commandForUpdate(Model $record, array $data): Command {
        return new FilamentAdapterEdgeTestCommand((string) $record->id);
    }
    public static function commandForDelete(Model $record): Command {
        return new FilamentAdapterEdgeTestCommand((string) $record->id);
    }
}

class FilamentAdapterEdgeTestPage {
    use DispatchesEventSourcedMutations;
    public static function getResource(): string { return FilamentAdapterEdgeTestResource::class; }
    
    public function testHandleRecordCreation(array $data): Model {
        return $this->handleRecordCreation($data);
    }

    public function testHandleRecordUpdate(Model $record, array $data): Model {
        return $this->handleRecordUpdate($record, $data);
    }
}

// --- Tests ---

it('resolves actor from user with only email', function () {
    $user = Mockery::mock(Model::class);
    $user->shouldReceive('getAuthIdentifier')->andReturn('user-456');
    $user->shouldReceive('offsetExists')->with('name')->andReturn(false);
    $user->shouldReceive('offsetExists')->with('email')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('email')->andReturn('jane@example.com');
    $user->shouldReceive('offsetExists')->with('id')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('id')->andReturn('user-456');
    
    Auth::shouldReceive('user')->andReturn($user);

    $actor = ActorFromAuth::resolve();
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);
    
    expect($decoded['id'] ?? null)->toBe('user-456')
        ->and($decoded['label'] ?? null)->toBe('jane@example.com');
});

it('resolves actor from user with neither name nor email (uses ID as label)', function () {
    $user = Mockery::mock(Model::class);
    $user->shouldReceive('getAuthIdentifier')->andReturn('user-789');
    $user->shouldReceive('offsetExists')->with('name')->andReturn(false);
    $user->shouldReceive('offsetExists')->with('email')->andReturn(false);
    $user->shouldReceive('offsetExists')->with('id')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('id')->andReturn('user-789');
    
    Auth::shouldReceive('user')->andReturn($user);

    $actor = ActorFromAuth::resolve();
    
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['id'] ?? null)->toBe('user-789')
        ->and($decoded['label'] ?? null)->toBe('user-789');
});

it('resolves actor using id property when getAuthIdentifier is missing', function () {
    $user = new class {
        public $id = 'prop-id';
    };
    
    Auth::shouldReceive('user')->andReturn($user);

    $actor = ActorFromAuth::resolve();
    
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['id'] ?? null)->toBe('prop-id')
        ->and($decoded['label'] ?? null)->toBe('prop-id');
});

it('DispatchCommand::run inherits correlation and actor from ambient WorkflowContext but uses fresh commandId', function () {
    $command = new FilamentAdapterEdgeTestCommand('test-id');
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public static ?string $actor = null;
        public static ?string $correlation = null;
        public static ?string $commandId = null;
        public function handle(FilamentAdapterEdgeTestCommand $command) {
            /** @var CausationContext $causation */
            $causation = app(CausationContext::class);
            self::$actor = $causation->currentActor();
            self::$correlation = $causation->currentCorrelationId();
            self::$commandId = $causation->currentCommandId();
            return 'dispatched';
        }
    };
    
    $bus->register(FilamentAdapterEdgeTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $ambient = new WorkflowContext(
        correlationId: 'ambient-corr',
        commandId: 'ambient-cmd',
        actor: 'AmbientActor'
    );

    $result = WorkflowContext::scope($ambient, function () use ($command) {
        return DispatchCommand::run($command);
    });
    
    expect($result)->toBe('dispatched');
    expect($handler::$actor)->toBe('AmbientActor');
    expect($handler::$correlation)->toBe('ambient-corr');
    expect($handler::$commandId)->not->toBeNull();
    expect($handler::$commandId)->not->toBe('ambient-cmd'); // Must be fresh
});

it('DispatchCommand::run bubbles up exceptions from the command bus', function () {
    $command = new FilamentAdapterEdgeTestCommand('fail-id');
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterEdgeTestCommand $command) {
            throw new \RuntimeException("Bus Error");
        }
    };
    
    $bus->register(FilamentAdapterEdgeTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    Auth::shouldReceive('user')->andReturn(null);

    expect(fn() => DispatchCommand::run($command))->toThrow(\RuntimeException::class, 'Bus Error');
});

it('handleRecordCreation fails fast when no last recorded event id is available for guarded reads', function () {
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterEdgeTestCommand $command) {
            // Command succeeds, but projection will fail next
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterEdgeTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(null);
    $queryMock->shouldReceive('findOrFail')->once()->andThrow(new ModelNotFoundException("Projection missing"));
    FilamentAdapterEdgeTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterEdgeTestPage();
    
    expect(fn() => $page->testHandleRecordCreation([]))->toThrow(ModelNotFoundException::class, 'Projection missing');
    
    FilamentAdapterEdgeTestModel::$queryMock = null;
});

it('handleRecordUpdate bubbles up refresh failures without synthetic retry loops', function () {
    $record = new FilamentAdapterEdgeTestModel(['id' => 'existing-id', 'version' => 1]);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterEdgeTestCommand $command) {
            return 'ok';
        }
    };
    $bus->register(FilamentAdapterEdgeTestCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(null);
    $queryMock->shouldReceive('findOrFail')->once()->andThrow(new ModelNotFoundException("Refresh failed"));
    FilamentAdapterEdgeTestModel::$queryMock = $queryMock;

    $page = new FilamentAdapterEdgeTestPage();
    
    expect(fn() => $page->testHandleRecordUpdate($record, []))->toThrow(ModelNotFoundException::class, 'Refresh failed');
    
    FilamentAdapterEdgeTestModel::$queryMock = null;
});
