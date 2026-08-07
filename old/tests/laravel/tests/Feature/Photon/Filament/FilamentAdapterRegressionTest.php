<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\Filament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\EventTypeRegistry;
use Tests\TestCase;
use Tests\Support\RefreshDatabaseWithRequiredPackageMigrations;

// --- Fixtures ---

class RegressionPost extends Model {
    protected $table = 'regression_posts';
    protected $guarded = [];
    public $incrementing = false;
    protected $keyType = 'string';
}

class CreateRegressionPost extends Command {
    public function __construct(public string $id, public string $title) {}
}

class UpdateRegressionPost extends Command {
    public function __construct(public string $id, public string $title) {}
}

class DeleteRegressionPost extends Command {
    public function __construct(public string $id) {}
}

class RegressionPostCreated extends Event {
    public function __construct(public string $id, public string $title) {
        parent::__construct();
    }
    public static function schemaVersion(): int { return 1; }
}

class RegressionPostUpdated extends Event {
    public function __construct(public string $id, public string $title) {
        parent::__construct();
    }
    public static function schemaVersion(): int { return 1; }
}

class RegressionPostDeleted extends Event {
    public function __construct(public string $id) {
        parent::__construct();
    }
    public static function schemaVersion(): int { return 1; }
}

class RegressionPostProjector extends Projector {
    public function applyRegressionPostCreated(RegressionPostCreated $event): void
    {
        RegressionPost::create([
            'id' => $event->id,
            'title' => $event->title,
        ]);
    }
    
    public function applyRegressionPostUpdated(RegressionPostUpdated $event): void
    {
        RegressionPost::where('id', $event->id)->update([
            'title' => $event->title,
        ]);
    }
    
    public function applyRegressionPostDeleted(RegressionPostDeleted $event): void
    {
        RegressionPost::where('id', $event->id)->delete();
    }
}

class RegressionPostResource extends EventSourcedResource
{
    public static function getModel(): string
    {
        return RegressionPost::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new CreateRegressionPost($newId, $data['title']);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new UpdateRegressionPost($record->id, $data['title']);
    }

    public static function commandForDelete(Model $record): Command
    {
        return new DeleteRegressionPost($record->id);
    }
}

class RegressionPostHandler {
    public function handle(Command $c): void {
        /** @var EventStore $store */
        $store = app(EventStore::class);
        if ($c instanceof CreateRegressionPost) {
            $store->append(new RegressionPostCreated($c->id, $c->title), 'post', $c->id, null);
        } elseif ($c instanceof UpdateRegressionPost) {
            $store->append(new RegressionPostUpdated($c->id, $c->title), 'post', $c->id, null);
        } elseif ($c instanceof DeleteRegressionPost) {
            $store->append(new RegressionPostDeleted($c->id), 'post', $c->id, null);
        }
    }
}

class RegressionPostPage {
    use DispatchesEventSourcedMutations;
    public static function getResource(): string { return RegressionPostResource::class; }
    
    public function create(array $data): Model { return $this->handleRecordCreation($data); }
    public function update(Model $record, array $data): Model { return $this->handleRecordUpdate($record, $data); }
    public function delete(Model $record): void { $this->handleRecordDeletion($record); }
}

final class FilamentAdapterRegressionTest extends TestCase
{
    use RefreshDatabaseWithRequiredPackageMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('regression_posts', function ($table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->timestamps();
        });
        
        /** @var EventTypeRegistry $types */
        $types = app(EventTypeRegistry::class);
        $types->register(RegressionPostCreated::class);
        $types->register(RegressionPostUpdated::class);
        $types->register(RegressionPostDeleted::class);

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        
        $bus->register(CreateRegressionPost::class, RegressionPostHandler::class);
        $bus->register(UpdateRegressionPost::class, RegressionPostHandler::class);
        $bus->register(DeleteRegressionPost::class, RegressionPostHandler::class);
        
        /** @var ProjectorRegistry $registry */
        $registry = app(ProjectorRegistry::class);
        $registry->register(new RegressionPostProjector());

        app(ReadBarrierRegistry::class)->register(new AggregateStateReadBarrier(
            app('db')->connection(),
            RegressionPostResource::readYourWritesSurface(),
            RegressionPost::class,
            relevantProjectors: [],
        ));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('regression_posts');
        parent::tearDown();
    }

    public function test_complete_crud_cycle_confirms_projected_state_is_updated(): void
    {
        $page = new RegressionPostPage();
        
        // CREATE
        $record = $page->create(['title' => 'Initial Title']);
        
        $this->assertInstanceOf(RegressionPost::class, $record);
        $this->assertEquals('Initial Title', $record->title);
        
        $this->assertDatabaseHas('regression_posts', [
            'id' => $record->id,
            'title' => 'Initial Title',
        ]);
        
        // UPDATE
        $updatedRecord = $page->update($record, ['title' => 'Updated Title']);
        
        $this->assertEquals('Updated Title', $updatedRecord->title);
        $this->assertDatabaseHas('regression_posts', [
            'id' => $record->id,
            'title' => 'Updated Title',
        ]);
        
        // DELETE
        $page->delete($updatedRecord);
        
        $this->assertDatabaseMissing('regression_posts', [
            'id' => $record->id,
        ]);
    }
}
