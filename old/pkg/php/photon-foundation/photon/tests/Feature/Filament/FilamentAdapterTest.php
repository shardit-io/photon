<?php

namespace Tests\Feature\Filament;

use Illuminate\Support\Facades\Auth;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Tests\TestCase;

final class DispatchCommandFixture extends Command {}

final class DispatchCommandEventFixture extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        ?string $eventId = null,
        ?\Init\Photon\VersionedState\EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class DispatchCommandFixtureHandler
{
    public static ?WorkflowContext $context = null;

    public function handle(Command $command): string
    {
        self::$context = WorkflowContext::current();

        return 'result';
    }
}

final class DispatchCommandEventFixtureHandler
{
    public static ?string $lastEventId = null;

    public function handle(Command $command): string
    {
        $aggregateId = 'dispatch-command-aggregate';
        /** @var EventTypeRegistry $types */
        $types = app(EventTypeRegistry::class);
        $types->register(DispatchCommandEventFixture::class);

        /** @var EventStore $store */
        $store = app(EventStore::class);
        $event = new DispatchCommandEventFixture($aggregateId);
        $store->append($event, 'dispatch_command_fixture', $aggregateId, 0);
        self::$lastEventId = $event->eventId;

        return 'result';
    }
}

class FilamentAdapterTest extends TestCase
{
    protected function tearDown(): void
    {
        DispatchCommandFixtureHandler::$context = null;
        DispatchCommandEventFixtureHandler::$lastEventId = null;

        parent::tearDown();
    }

    public function test_actor_from_auth_resolves_system_for_guest(): void
    {
        Auth::shouldReceive('user')->andReturn(null);

        $this->assertEquals('System', ActorFromAuth::resolve());
    }

    public function test_actor_from_auth_resolves_user_identifier(): void
    {
        $user = new class {
            public string $name = 'John Doe';

            public function getAuthIdentifier(): int
            {
                return 123;
            }
        };

        $actor = ActorFromAuth::standardize($user);
        $decoded = json_decode($actor, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('123', $decoded['id'] ?? null);
        $this->assertSame('John Doe', $decoded['label'] ?? null);
    }

    public function test_dispatch_command_seeds_workflow_context(): void
    {
        $command = new DispatchCommandFixture;

        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(DispatchCommandFixture::class, DispatchCommandFixtureHandler::class);

        $result = DispatchCommand::run($command);

        $this->assertEquals('result', $result);
        $this->assertNotNull(DispatchCommandFixtureHandler::$context);
        $this->assertNotNull(DispatchCommandFixtureHandler::$context?->correlationId);
        $this->assertNotNull(DispatchCommandFixtureHandler::$context?->commandId);
        $this->assertEquals('System', DispatchCommandFixtureHandler::$context?->actor);
        $this->assertNull(WorkflowContext::current());
    }

    public function test_dispatch_command_exposes_the_last_recorded_event_id_from_causation_context(): void
    {
        /** @var CommandBus $bus */
        $bus = app(CommandBus::class);
        $bus->register(DispatchCommandFixture::class, DispatchCommandEventFixtureHandler::class);

        $result = DispatchCommand::run(new DispatchCommandFixture);

        $this->assertSame('result', $result);
        $this->assertNotNull(DispatchCommandEventFixtureHandler::$lastEventId);
        $this->assertSame(
            DispatchCommandEventFixtureHandler::$lastEventId,
            DispatchCommand::lastRecordedEventId(),
        );
    }
}
