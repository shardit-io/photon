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
use Init\Photon\VersionedState\ConcurrencyException;
use Mockery;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\ModelNotFoundException;

// --- Fixtures ---

class FilamentAdapterProbingModel extends Model {
    protected $guarded = [];
    public static $queryMock;
    public static function query() { return self::$queryMock ?? parent::query(); }
}

class FilamentAdapterProbingCommand extends Command {
    public function __construct(public string $id) {}
}

class FilamentAdapterProbingResource extends EventSourcedResource
{
    public static function getModel(): string { return FilamentAdapterProbingModel::class; }
    public static function commandForCreate(array $data, string $newId): Command {
        return new FilamentAdapterProbingCommand((string) $newId);
    }
    public static function commandForUpdate(Model $record, array $data): Command {
        return new FilamentAdapterProbingCommand((string) $record->id);
    }
    public static function commandForDelete(Model $record): Command {
        return new FilamentAdapterProbingCommand((string) $record->id);
    }
}

class FilamentAdapterProbingPage {
    use DispatchesEventSourcedMutations;
    public static function getResource(): string { return FilamentAdapterProbingResource::class; }
    
    public function testHandleRecordDeletion(Model $record): void {
        $this->handleRecordDeletion($record);
    }

    public function testHandleRecordUpdate(Model $record, array $data): Model {
        return $this->handleRecordUpdate($record, $data);
    }
}

// --- Tests ---

it('handleRecordUpdate returns the first projection that already satisfies minVersion', function () {
    $record = new FilamentAdapterProbingModel(['id' => 'v-test', 'version' => 5]);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterProbingCommand $command) { return 'ok'; }
    };
    $bus->register(FilamentAdapterProbingCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(
        new FilamentAdapterProbingModel(['id' => 'v-test', 'version' => 6])
    );
    FilamentAdapterProbingModel::$queryMock = $queryMock;

    $page = new FilamentAdapterProbingPage();
    $result = $page->testHandleRecordUpdate($record, []);
    
    expect($result->version)->toBe(6);
    FilamentAdapterProbingModel::$queryMock = null;
});

it('handleRecordDeletion completes when the first guarded read already sees the record missing', function () {
    $record = new FilamentAdapterProbingModel(['id' => 'del-test']);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterProbingCommand $command) { return 'ok'; }
    };
    $bus->register(FilamentAdapterProbingCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(null);
    FilamentAdapterProbingModel::$queryMock = $queryMock;

    $page = new FilamentAdapterProbingPage();
    $page->testHandleRecordDeletion($record);
    
    // If it reached here without exception, it worked
    expect(true)->toBeTrue();
    FilamentAdapterProbingModel::$queryMock = null;
});

it('DispatchCommand::run propagates ConcurrencyException', function () {
    $command = new FilamentAdapterProbingCommand('concurrent-id');
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterProbingCommand $command) {
            throw new ConcurrencyException("TestAggregate", "concurrent-id", 1, 2);
        }
    };
    
    $bus->register(FilamentAdapterProbingCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    expect(fn() => DispatchCommand::run($command))->toThrow(ConcurrencyException::class, 'Concurrency conflict for TestAggregate concurrent-id');
});

it('ActorFromAuth handles system user when auth is completely empty', function () {
    Auth::shouldReceive('user')->andReturn(null);
    
    // In many test environments Filament::auth() might fail if not fully booted,
    // but standardized standardize() should handle null.
    
    $actor = ActorFromAuth::resolve();
    expect($actor)->toBe('System');
});

it('ActorFromAuth standardize handles objects without getAuthIdentifier', function () {
    $user = (object) ['id' => 'obj-id', 'name' => 'Obj Name'];
    
    $actor = ActorFromAuth::standardize($user);
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);
    
    expect($decoded)->toBe([
        'type' => 'stdClass',
        'id' => 'obj-id',
        'label' => 'Obj Name',
    ]);
});

it('handleRecordUpdate falls back to findOrFail when the first read is still stale', function () {
    $record = new FilamentAdapterProbingModel(['id' => 'stale-test', 'version' => 5]);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterProbingCommand $command) { return 'ok'; }
    };
    $bus->register(FilamentAdapterProbingCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(
        new FilamentAdapterProbingModel(['id' => 'stale-test', 'version' => 5])
    );
    $queryMock->shouldReceive('findOrFail')->once()->andReturn(
        new FilamentAdapterProbingModel(['id' => 'stale-test', 'version' => 5])
    );
    FilamentAdapterProbingModel::$queryMock = $queryMock;

    $page = new FilamentAdapterProbingPage();
    $result = $page->testHandleRecordUpdate($record, []);
    
    // It returns the stale record instead of throwing (better than 404 for updates)
    expect($result->version)->toBe(5);
    FilamentAdapterProbingModel::$queryMock = null;
});

it('respects projection retry configuration', function () {
    config(['photon-filament.projection_retry.max_attempts' => 2]);
    config(['photon-filament.projection_retry.delay_us' => 100]); // very fast

    $record = new FilamentAdapterProbingModel(['id' => 'conf-test', 'version' => 1]);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterProbingCommand $command) { return 'ok'; }
    };
    $bus->register(FilamentAdapterProbingCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->once()->andReturn(null);
    $queryMock->shouldReceive('findOrFail')->once()->andThrow(new ModelNotFoundException());
    FilamentAdapterProbingModel::$queryMock = $queryMock;

    $page = new FilamentAdapterProbingPage();
    expect(fn() => $page->testHandleRecordUpdate($record, []))->toThrow(ModelNotFoundException::class);
    
    FilamentAdapterProbingModel::$queryMock = null;
});

it('ActorFromAuth standardize handles users with pipe characters in label', function () {
    $user = new class extends Model {
        public function getAuthIdentifier() { return 'user-1'; }
        public function getAttribute($key) {
            if ($key === 'name') return 'User | With | Pipes';
            return parent::getAttribute($key);
        }
    };

    $actor = ActorFromAuth::standardize($user);
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);
    
    expect($decoded['id'] ?? null)->toBe('user-1')
        ->and($decoded['label'] ?? null)->toBe('User | With | Pipes');
});
