<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\Filament\EventSourcedRelationManager;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use ReflectionProperty;
use Tests\TestCase;

class RelationManagerPost extends Model
{
    protected $table = 'relation_manager_posts';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    public function comments(): HasMany
    {
        return $this->hasMany(RelationManagerComment::class, 'post_id');
    }
}

class RelationManagerComment extends Model
{
    protected $table = 'relation_manager_comments';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}

class CreateRelationManagerComment extends Command
{
    public function __construct(
        public string $postId,
        public string $body,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}

class UpdateRelationManagerComment extends Command
{
    public function __construct(
        public string $postId,
        public string $commentId,
        public string $body,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}

class DeleteRelationManagerComment extends Command
{
    public function __construct(
        public string $postId,
        public string $commentId,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}

class RestoreRelationManagerComment extends Command
{
    public function __construct(
        public string $postId,
        public string $commentId,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}

class RelationManagerCommentHandler
{
    public static ?Command $lastCommand = null;

    public static ?WorkflowContext $lastWorkflowContext = null;

    public function handle(Command $command): void
    {
        self::$lastCommand = $command;
        self::$lastWorkflowContext = WorkflowContext::current();

        if ($command instanceof CreateRelationManagerComment) {
            RelationManagerComment::query()->create([
                'id' => 'comment-created',
                'post_id' => $command->postId,
                'body' => $command->body,
                'version' => 1,
            ]);

            return;
        }

        if ($command instanceof UpdateRelationManagerComment) {
            $record = RelationManagerComment::query()->findOrFail($command->commentId);
            $record->update([
                'body' => $command->body,
                'version' => ((int) $record->version) + 1,
            ]);

            return;
        }

        if ($command instanceof DeleteRelationManagerComment) {
            RelationManagerComment::query()
                ->whereKey($command->commentId)
                ->delete();
        }
    }
}

final class RelationManagerCommentListBarrier implements ReadBarrier
{
    public function surface(): string
    {
        return RelationManagerFixture::class.':list';
    }

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        if (! is_array($subject)) {
            return false;
        }

        $knownKeys = array_values(array_map('strval', $subject['existing_keys'] ?? []));

        return RelationManagerComment::query()
            ->where('post_id', (string) ($subject['owner_id'] ?? ''))
            ->get()
            ->contains(static fn (RelationManagerComment $record): bool => ! in_array((string) $record->getKey(), $knownKeys, true));
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void {}
}

class RelationManagerFixture extends EventSourcedRelationManager
{
    protected static string $relationship = 'comments';

    public static ?Command $lastCreateCommand = null;

    public static ?Command $lastUpdateCommand = null;

    public static ?Command $lastDeleteCommand = null;

    protected function configureTable(Table $table): Table
    {
        return $table;
    }

    protected function relationRecordReadSurface(string $modelClass, bool $expectDeleted = false): string
    {
        return 'relation_manager.comment.detail';
    }

    protected function commandForCreate(Model $ownerRecord, array $data): Command
    {
        return self::$lastCreateCommand = new CreateRelationManagerComment(
            postId: (string) $ownerRecord->getKey(),
            body: (string) $data['body'],
            expectedAggregateVersion: isset($data['expected_aggregate_version']) ? (int) $data['expected_aggregate_version'] : null,
        );
    }

    protected function commandForUpdate(Model $ownerRecord, Model $record, array $data): Command
    {
        return self::$lastUpdateCommand = new UpdateRelationManagerComment(
            postId: (string) $ownerRecord->getKey(),
            commentId: (string) $record->getKey(),
            body: (string) $data['body'],
            expectedAggregateVersion: isset($data['expected_aggregate_version']) ? (int) $data['expected_aggregate_version'] : null,
        );
    }

    protected function commandForDelete(Model $ownerRecord, Model $record): Command
    {
        return self::$lastDeleteCommand = new DeleteRelationManagerComment(
            postId: (string) $ownerRecord->getKey(),
            commentId: (string) $record->getKey(),
            expectedAggregateVersion: $this->currentExpectedAggregateVersion(),
        );
    }

    public function createComment(array $data): Model
    {
        return $this->handleRelationRecordCreation($data);
    }

    public function updateComment(Model $record, array $data): Model
    {
        return $this->handleRelationRecordUpdate($record, $data);
    }

    public function deleteComment(Model $record): void
    {
        $this->handleRelationRecordDeletion($record);
    }

    public function restoreComment(Model $record): mixed
    {
        return $this->dispatchRelationCommand(new RestoreRelationManagerComment(
            postId: (string) $this->getOwnerRecord()->getKey(),
            commentId: (string) $record->getKey(),
            expectedAggregateVersion: $this->currentExpectedAggregateVersion(),
        ));
    }
}

final class EventSourcedRelationManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('relation_manager_posts', function ($table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        Schema::create('relation_manager_comments', function ($table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id');
            $table->string('body');
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        /** @var ReadBarrierRegistry $registry */
        $registry = app(ReadBarrierRegistry::class);
        $registry->register(new RelationManagerCommentListBarrier);
        $registry->register(new AggregateStateReadBarrier(
            app('db')->connection(),
            'relation_manager.comment.detail',
            RelationManagerComment::class,
        ));
    }

    protected function tearDown(): void
    {
        RelationManagerCommentHandler::$lastCommand = null;
        RelationManagerCommentHandler::$lastWorkflowContext = null;
        RelationManagerFixture::$lastCreateCommand = null;
        RelationManagerFixture::$lastUpdateCommand = null;
        RelationManagerFixture::$lastDeleteCommand = null;

        Schema::dropIfExists('relation_manager_comments');
        Schema::dropIfExists('relation_manager_posts');

        parent::tearDown();
    }

    public function test_relation_manager_create_update_and_delete_reuse_the_preserved_parent_expected_version(): void
    {
        $this->registerCommandHandlers();

        $ownerRecord = RelationManagerPost::query()->create([
            'id' => 'post-1',
            'version' => 4,
        ]);

        $manager = new RelationManagerFixture;
        $manager->ownerRecord = $ownerRecord;

        $state = app(EventSourcedFormState::class);
        $state->storeExpectedAggregateVersion($manager, $ownerRecord, 4);

        $createdRecord = $manager->createComment([
            'body' => 'First body',
        ]);

        $this->assertSame('comment-created', $createdRecord->getKey());
        $this->assertInstanceOf(CreateRelationManagerComment::class, RelationManagerFixture::$lastCreateCommand);
        $this->assertSame(4, RelationManagerFixture::$lastCreateCommand?->expectedAggregateVersion);

        $manager->photonEventSourcedFormState = [
            ...$manager->photonEventSourcedFormState,
            'expected_aggregate_versions' => [
                'default' => [
                    'record_key' => 'post-1',
                    'expected_aggregate_version' => 4,
                ],
            ],
        ];

        $updatedRecord = $manager->updateComment($createdRecord, [
            'body' => 'Updated body',
        ]);

        $this->assertSame('Updated body', $updatedRecord->body);
        $this->assertSame(2, $updatedRecord->version);
        $this->assertInstanceOf(UpdateRelationManagerComment::class, RelationManagerFixture::$lastUpdateCommand);
        $this->assertSame(4, RelationManagerFixture::$lastUpdateCommand?->expectedAggregateVersion);

        $manager->deleteComment($updatedRecord);

        $this->assertDatabaseMissing('relation_manager_comments', [
            'id' => 'comment-created',
        ]);
        $this->assertInstanceOf(DeleteRelationManagerComment::class, RelationManagerFixture::$lastDeleteCommand);
        $this->assertSame(4, RelationManagerFixture::$lastDeleteCommand?->expectedAggregateVersion);
    }

    public function test_relation_manager_table_adds_event_sourced_default_actions(): void
    {
        $manager = new RelationManagerFixture;
        $manager->ownerRecord = new RelationManagerPost([
            'id' => 'post-1',
            'version' => 2,
        ]);

        $table = $manager->table(Table::make($manager));

        $this->assertTrue($table->hasAction('create'));
        $this->assertTrue($table->hasAction('edit'));
        $this->assertTrue($table->hasAction('delete'));
    }

    public function test_custom_relation_manager_actions_can_dispatch_through_the_shared_wrapper(): void
    {
        $manager = new RelationManagerFixture;
        $manager->ownerRecord = new RelationManagerPost([
            'id' => 'post-1',
            'version' => 4,
        ]);

        app(EventSourcedFormState::class)->storeExpectedAggregateVersion($manager, $manager->ownerRecord, 4);
        $this->registerCommandHandlers();

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(RestoreRelationManagerComment::class, RelationManagerCommentHandler::class);

        $comment = new RelationManagerComment([
            'id' => 'comment-1',
            'post_id' => 'post-1',
            'version' => 2,
        ]);

        $this->assertNull($manager->restoreComment($comment));
        $this->assertInstanceOf(RestoreRelationManagerComment::class, RelationManagerCommentHandler::$lastCommand);
        $this->assertSame(4, RelationManagerCommentHandler::$lastCommand?->expectedAggregateVersion);
        $this->assertNotNull(RelationManagerCommentHandler::$lastWorkflowContext);
        $this->assertNotNull(RelationManagerCommentHandler::$lastWorkflowContext?->correlationId);
        $this->assertNotNull(RelationManagerCommentHandler::$lastWorkflowContext?->commandId);
        $this->assertNull(WorkflowContext::current());
    }

    public function test_relation_manager_state_bag_is_livewire_locked(): void
    {
        $property = new ReflectionProperty(EventSourcedRelationManager::class, 'photonEventSourcedFormState');
        $attributes = $property->getAttributes(\Livewire\Attributes\Locked::class);

        $this->assertCount(1, $attributes);
    }

    private function registerCommandHandlers(): void
    {
        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);

        $bus->register(CreateRelationManagerComment::class, RelationManagerCommentHandler::class);
        $bus->register(UpdateRelationManagerComment::class, RelationManagerCommentHandler::class);
        $bus->register(DeleteRelationManagerComment::class, RelationManagerCommentHandler::class);

        app()->instance(RelationManagerCommentHandler::class, new RelationManagerCommentHandler);
    }
}
