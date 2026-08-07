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
use Mockery;
use Illuminate\Database\Eloquent\ModelNotFoundException;

// --- Fixtures ---

class FilamentAdapterFailureModel extends Model {
    protected $guarded = [];
    public static $queryMock;
    public static function query() { return self::$queryMock ?? parent::query(); }
}

class FilamentAdapterFailureCommand extends Command {
    public function __construct(public string $id) {}
}

class FilamentAdapterFailureResource extends EventSourcedResource
{
    public static function getModel(): string { return FilamentAdapterFailureModel::class; }
    public static function commandForCreate(array $data, string $newId): Command {
        return new FilamentAdapterFailureCommand((string) $newId);
    }
    public static function commandForUpdate(Model $record, array $data): Command {
        return new FilamentAdapterFailureCommand((string) $record->id);
    }
    public static function commandForDelete(Model $record): Command {
        return new FilamentAdapterFailureCommand((string) $record->id);
    }
}

class FilamentAdapterFailurePage {
    use DispatchesEventSourcedMutations;
    public static function getResource(): string { return FilamentAdapterFailureResource::class; }
    
    public function testHandleRecordDeletion(Model $record): void {
        $this->handleRecordDeletion($record);
    }
}

// --- Tests ---

it('handleRecordDeletion returns even if record is not deleted (timeout)', function () {
    $record = new FilamentAdapterFailureModel(['id' => 'not-deleted-id']);
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterFailureCommand $command) { return 'ok'; }
    };
    $bus->register(FilamentAdapterFailureCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $queryMock = Mockery::mock();
    // Always returns the record (never deleted)
    $queryMock->shouldReceive('find')->once()->andReturn($record);
    FilamentAdapterFailureModel::$queryMock = $queryMock;

    config(['photon-filament.projection_retry.max_attempts' => 5]);

    $page = new FilamentAdapterFailurePage();
    $page->testHandleRecordDeletion($record);
    
    // If it reaches here without exception, it worked (it doesn't throw on deletion failure)
    expect(true)->toBeTrue();
    FilamentAdapterFailureModel::$queryMock = null;
});

it('ActorFromAuth handles user object with null ID from getAuthIdentifier', function () {
    $user = Mockery::mock(Model::class);
    $user->shouldReceive('getAuthIdentifier')->andReturn(null);
    $user->shouldReceive('offsetExists')->with('name')->andReturn(false);
    $user->shouldReceive('offsetExists')->with('email')->andReturn(false);
    $user->shouldReceive('offsetExists')->with('id')->andReturn(true);
    $user->shouldReceive('getAttribute')->with('id')->andReturn('fallback-id');
    
    $actor = ActorFromAuth::standardize($user);
    $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);
    
    expect($decoded['id'] ?? null)->toBe('fallback-id')
        ->and($decoded['label'] ?? null)->toBe('fallback-id');
});

it('ActorFromAuth handles user object with no ID at all', function () {
    $user = new \stdClass();
    
    $actor = ActorFromAuth::standardize($user);
    
    expect($actor)->toBe('System');
});

it('DispatchCommand::run restores ambient context after exception', function () {
    $command = new FilamentAdapterFailureCommand('fail-id');
    
    $bus = app(CommandBus::class);
    $handler = new class {
        public function handle(FilamentAdapterFailureCommand $command) {
            throw new \RuntimeException("Bus Error");
        }
    };
    $bus->register(FilamentAdapterFailureCommand::class, $handler::class);
    app()->instance($handler::class, $handler);

    $ambient = new WorkflowContext(
        correlationId: 'ambient-corr',
        commandId: 'ambient-cmd'
    );
    
    WorkflowContext::scope($ambient, function() use ($command) {
        try {
            DispatchCommand::run($command);
        } catch (\RuntimeException $e) {
            // caught
        }
        
        expect(WorkflowContext::current())->not->toBeNull();
        expect(WorkflowContext::current()->correlationId)->toBe('ambient-corr');
    });
    
    expect(WorkflowContext::current())->toBeNull();
});

it('waitForProjection handles integer IDs correctly', function () {
    $record = new FilamentAdapterFailureModel(['id' => 123, 'version' => 1]);
    
    $queryMock = Mockery::mock();
    $queryMock->shouldReceive('find')->with(123)->andReturn($record);
    FilamentAdapterFailureModel::$queryMock = $queryMock;

    $page = new class {
        use DispatchesEventSourcedMutations;
        public static function getResource(): string { return FilamentAdapterFailureResource::class; }
        public function testWait($id) {
            return $this->waitForProjection(FilamentAdapterFailureModel::class, $id);
        }
    };
    
    $result = $page->testWait(123);
    expect($result->id)->toBe(123);
    
    FilamentAdapterFailureModel::$queryMock = null;
});
