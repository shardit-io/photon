<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Filament\Bulk\BulkActionDefinition;
use Init\Photon\Filament\Bulk\BulkActionReport;
use Init\Photon\Filament\Bulk\BulkActionReversibility;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\Filament\EventSourcedRelationManager;
use Init\Photon\Filament\InlineEdit\InlineEditCommand;
use Init\Photon\Filament\InlineEdit\InlineEditNotSupportedException;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Operations\ClassifiesReversibility;
use Init\Photon\VersionedState\Validation\SharedValidator;
use Tests\TestCase;

class BulkInlineOwner extends Model
{
    protected $table = 'bulk_inline_owners';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    public function comments(): HasMany
    {
        return $this->hasMany(BulkInlineComment::class, 'owner_id');
    }
}

class BulkInlineComment extends Model
{
    protected $table = 'bulk_inline_comments';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}

class RenameBulkInlineComment extends Command
{
    public function __construct(
        public string $ownerId,
        public string $commentId,
        public string $body,
        public ?int $expectedVersion,
    ) {
        parent::__construct($expectedVersion);
    }
}

class HideBulkInlineComment extends Command
    implements ClassifiesReversibility
{
    public function __construct(
        public string $ownerId,
        public string $commentId,
        public string $reason,
    ) {
        parent::__construct();
    }

    public static function reversibility(): BulkActionReversibility
    {
        return BulkActionReversibility::irreversible('Hidden comments are restored through explicit follow-up commands.');
    }
}

class BulkInlineHandler
{
    public static ?RenameBulkInlineComment $lastRename = null;

    public function handle(Command $command): void
    {
        if ($command instanceof RenameBulkInlineComment) {
            self::$lastRename = $command;

            $record = BulkInlineComment::query()->findOrFail($command->commentId);
            $record->update([
                'body' => $command->body,
                'version' => ((int) $record->version) + 1,
            ]);

            return;
        }

        if ($command instanceof HideBulkInlineComment) {
            if ($command->commentId === 'comment-2') {
                throw new \RuntimeException('comment-2 rejected');
            }

            $record = BulkInlineComment::query()->findOrFail($command->commentId);
            $record->update([
                'hidden' => 1,
                'reason' => $command->reason,
                'version' => ((int) $record->version) + 1,
            ]);
        }
    }
}

class InlineGuardRelationManagerFixture extends EventSourcedRelationManager
{
    protected static string $relationship = 'comments';

    protected function configureTable(Table $table): Table
    {
        return $table->columns([
            TextInputColumn::make('body'),
        ]);
    }

    protected function commandForCreate(Model $ownerRecord, array $data): Command
    {
        throw new \LogicException('Not used in this test.');
    }

    protected function commandForUpdate(Model $ownerRecord, Model $record, array $data): Command
    {
        throw new \LogicException('Not used in this test.');
    }

    protected function commandForDelete(Model $ownerRecord, Model $record): Command
    {
        throw new \LogicException('Not used in this test.');
    }
}

class BulkInlineRelationManagerFixture extends InlineGuardRelationManagerFixture
{
    public static function sharedValidator(): ?SharedValidator
    {
        return SharedValidator::for(['reason'])->rules([
            'reason' => ['required', 'string', 'min:3'],
        ]);
    }

    public static function inlineEditCommands(): array
    {
        return [
            'body' => InlineEditCommand::make()
                ->sharedValidator(SharedValidator::for(['body'])->rules([
                    'body' => ['required', 'string', 'min:3'],
                ]))
                ->toCommand(fn (object $record, mixed $value, ?int $expectedVersion): Command => new RenameBulkInlineComment(
                    ownerId: (string) $record->owner_id,
                    commentId: (string) $record->getKey(),
                    body: (string) $value,
                    expectedVersion: $expectedVersion,
                )),
        ];
    }

    public static function bulkActionDefinitions(): array
    {
        return [
            BulkActionDefinition::make('hide')
                ->confirmationFields(['reason'])
                ->mapConfirmationToInput(fn (array $modal): array => [
                    'reason' => trim((string) $modal['reason']),
                ])
                ->dispatchEach(HideBulkInlineComment::class, fn (object $record, array $input): Command => new HideBulkInlineComment(
                    ownerId: (string) $record->owner_id,
                    commentId: (string) $record->getKey(),
                    reason: $input['reason'],
                )),
        ];
    }
}

final class EventSourcedRelationManagerBulkInlineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('bulk_inline_owners', function ($table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        Schema::create('bulk_inline_comments', function ($table): void {
            $table->uuid('id')->primary();
            $table->uuid('owner_id');
            $table->string('body');
            $table->boolean('hidden')->default(false);
            $table->string('reason')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        BulkInlineOwner::query()->create([
            'id' => 'owner-1',
            'version' => 9,
        ]);

        BulkInlineComment::query()->create([
            'id' => 'comment-1',
            'owner_id' => 'owner-1',
            'body' => 'Original',
            'hidden' => 0,
            'version' => 1,
        ]);

        BulkInlineComment::query()->create([
            'id' => 'comment-2',
            'owner_id' => 'owner-1',
            'body' => 'Second',
            'hidden' => 0,
            'version' => 1,
        ]);

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(RenameBulkInlineComment::class, BulkInlineHandler::class);
        $bus->register(HideBulkInlineComment::class, BulkInlineHandler::class);
    }

    protected function tearDown(): void
    {
        BulkInlineHandler::$lastRename = null;

        Schema::dropIfExists('bulk_inline_comments');
        Schema::dropIfExists('bulk_inline_owners');

        parent::tearDown();
    }

    public function test_relation_manager_rejects_implicit_inline_edit_when_no_mapping_exists(): void
    {
        $manager = new InlineGuardRelationManagerFixture;
        $manager->ownerRecord = BulkInlineOwner::query()->findOrFail('owner-1');

        $table = $manager->table(Table::make($manager));
        $column = $table->getColumns()['body'];
        $column->record(BulkInlineComment::query()->findOrFail('comment-1'));

        $this->expectException(InlineEditNotSupportedException::class);
        $column->updateState('Blocked');
    }

    public function test_relation_manager_inline_edit_dispatches_mini_command_with_preserved_expected_version(): void
    {
        $manager = new BulkInlineRelationManagerFixture;
        $manager->ownerRecord = BulkInlineOwner::query()->findOrFail('owner-1');

        app(EventSourcedFormState::class)->storeExpectedAggregateVersion($manager, $manager->ownerRecord, 9);

        $table = $manager->table(Table::make($manager));
        $column = $table->getColumns()['body'];
        $column->record(BulkInlineComment::query()->findOrFail('comment-1'));

        $result = $column->updateState('Renamed');

        $this->assertSame('Renamed', $result);
        $this->assertSame(9, BulkInlineHandler::$lastRename?->expectedVersion);
        $this->assertDatabaseHas('bulk_inline_comments', [
            'id' => 'comment-1',
            'body' => 'Renamed',
            'version' => 2,
        ]);
    }

    public function test_relation_manager_bulk_action_uses_dispatcher_and_modal_mapping(): void
    {
        Auth::shouldReceive('user')->andReturn(new class {
            public string $name = 'Relation Manager Admin';

            public function getAuthIdentifier(): int
            {
                return 55;
            }
        });

        $manager = new BulkInlineRelationManagerFixture;
        $manager->ownerRecord = BulkInlineOwner::query()->findOrFail('owner-1');

        $table = $manager->table(Table::make($manager));
        $action = $table->getFlatBulkActions()['hide'];

        /** @var BulkActionReport $report */
        $report = $action->call([
            'records' => new Collection([
                BulkInlineComment::query()->findOrFail('comment-1'),
                BulkInlineComment::query()->findOrFail('comment-2'),
            ]),
            'data' => ['reason' => '  cleanup  '],
        ]);

        $this->assertSame('cleanup', $report->input['reason']);
        $this->assertCount(2, $report->results);
        $this->assertSame('passed', $report->results[0]->status);
        $this->assertSame('failed', $report->results[1]->status);
        $this->assertDatabaseHas('bulk_inline_comments', [
            'id' => 'comment-1',
            'hidden' => 1,
            'reason' => 'cleanup',
            'version' => 2,
        ]);
        $this->assertDatabaseHas('bulk_inline_comments', [
            'id' => 'comment-2',
            'hidden' => 0,
            'version' => 1,
        ]);
    }
}
