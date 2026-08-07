<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Validation\SharedValidator;
use Tests\TestCase;

class SharedValidatorPost extends Model
{
    protected $table = 'shared_validator_posts';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}

class CreateSharedValidatorPost extends Command
{
    public function __construct(
        public string $id,
        public string $title,
    ) {
        parent::__construct();
    }
}

class SharedValidatorFixtureResource extends EventSourcedResource
{
    public static SharedValidator $validator;

    public static function getModel(): string
    {
        return SharedValidatorPost::class;
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new CreateSharedValidatorPost($newId, $data['title']);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new CreateSharedValidatorPost((string) $record->getKey(), $data['title']);
    }

    public static function commandForDelete(Model $record): Command
    {
        return new CreateSharedValidatorPost((string) $record->getKey(), (string) $record->title);
    }

    public static function sharedValidator(): ?SharedValidator
    {
        return self::$validator;
    }
}

class SharedValidatorFixtureHandler
{
    public static ?SharedValidator $validatorSeen = null;

    public static int $calls = 0;

    public function handle(CreateSharedValidatorPost $command): void
    {
        self::$calls++;
        self::$validatorSeen = SharedValidatorFixtureResource::sharedValidator();
        SharedValidatorFixtureResource::sharedValidator()?->validate([
            'title' => $command->title,
        ]);

        SharedValidatorPost::query()->create([
            'id' => $command->id,
            'title' => $command->title,
        ]);
    }
}

class SharedValidatorAggregate
{
    public static function normalizeTitle(SharedValidator $validator, mixed $title): string
    {
        return (string) $validator->validated('title', $title);
    }
}

class SharedValidatorFixturePage
{
    use DispatchesEventSourcedMutations;

    public static function getResource(): string
    {
        return SharedValidatorFixtureResource::class;
    }

    public function create(array $data): Model
    {
        return $this->handleRecordCreation($data);
    }
}

final class SharedValidatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('shared_validator_posts', function ($table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->timestamps();
        });

        SharedValidatorFixtureResource::$validator = SharedValidator::for(['title'])->rules([
            'title' => ['required', 'string', 'max:12'],
        ]);

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(CreateSharedValidatorPost::class, SharedValidatorFixtureHandler::class);
    }

    protected function tearDown(): void
    {
        SharedValidatorFixtureHandler::$validatorSeen = null;
        SharedValidatorFixtureHandler::$calls = 0;

        Schema::dropIfExists('shared_validator_posts');

        parent::tearDown();
    }

    public function test_shared_validator_object_is_reused_across_filament_handler_and_aggregate_layers(): void
    {
        $page = new SharedValidatorFixturePage;

        $record = $page->create(['title' => 'Photon']);

        $this->assertSame('Photon', $record->title);
        $this->assertSame(SharedValidatorFixtureResource::$validator, SharedValidatorFixtureHandler::$validatorSeen);
        $this->assertSame('Photon', SharedValidatorAggregate::normalizeTitle(
            SharedValidatorFixtureResource::$validator,
            'Photon',
        ));
    }

    public function test_shared_validator_blocks_invalid_data_before_command_dispatch(): void
    {
        $page = new SharedValidatorFixturePage;

        $this->expectException(ValidationException::class);

        try {
            $page->create(['title' => 'Title that is too long']);
        } finally {
            $this->assertSame(0, SharedValidatorFixtureHandler::$calls);
        }
    }
}
