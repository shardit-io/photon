<?php

declare(strict_types=1);

namespace Tests\Feature\Sdk;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\Filament\EventSourcedPages;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Sdk\AggregateCommand;
use Init\Photon\Sdk\Command as SdkCommand;
use Init\Photon\Sdk\CommandBus as SdkCommandBus;
use Init\Photon\Sdk\EventStore as SdkEventStore;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Tests\TestCase;

final class PublicApiTest extends TestCase
{
    public function test_public_command_bus_and_event_store_alias_the_runtime_singletons(): void
    {
        self::assertSame(app(EventStore::class), app(SdkEventStore::class));
        self::assertSame(app(CommandBus::class), app(SdkCommandBus::class));
    }

    public function test_schema_validator_can_be_used_as_the_public_filament_boundary_type(): void
    {
        $validator = SdkFixtureResource::sharedValidator();

        self::assertInstanceOf(SchemaValidator::class, $validator);
        self::assertSame(['title'], $validator?->fields());
        self::assertSame(
            ['title' => 'Photon'],
            $validator?->validate(['title' => 'Photon']),
        );
    }

    public function test_public_testing_symbols_exist(): void
    {
        self::assertTrue(class_exists(\Init\Photon\Sdk\Testing\AggregateTestCase::class));
        self::assertTrue(class_exists(\Init\Photon\Sdk\Testing\ProjectionTestCase::class));
        self::assertTrue(class_exists(\Init\Photon\Sdk\Testing\CorrectionTestCase::class));
        self::assertTrue(class_exists(\Init\Photon\Sdk\Testing\UpcasterTestCase::class));
    }

    public function test_public_aggregate_command_contract_stays_runtime_compatible(): void
    {
        $command = new SdkFixtureCommand('sdk-fixture-1');

        self::assertInstanceOf(SdkCommand::class, $command);
        self::assertInstanceOf(\Init\Photon\VersionedState\Command::class, $command);
        self::assertInstanceOf(AggregateCommand::class, $command);
        self::assertInstanceOf(\Init\Photon\VersionedState\AggregateScopedCommand::class, $command);
    }
}

final class SdkFixtureCommand extends SdkCommand implements AggregateCommand
{
    public function __construct(
        public readonly string $id,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return 'sdk_fixture';
    }

    public function aggregateId(): string
    {
        return $this->id;
    }
}

final class SdkFixtureResource extends EventSourcedResource
{
    public static function getModel(): string
    {
        return SdkFixtureProjection::class;
    }

    public static function eventSourcedPages(): EventSourcedPages
    {
        throw new \LogicException('Not needed for SDK public API tests.');
    }

    public static function commandForCreate(array $data, string $newId): SdkCommand
    {
        return new SdkFixtureCommand($newId, 0);
    }

    public static function commandForUpdate(Model $record, array $data): SdkCommand
    {
        return new SdkFixtureCommand((string) $record->getKey(), 1);
    }

    public static function commandForDelete(Model $record): SdkCommand
    {
        return new SdkFixtureCommand((string) $record->getKey(), 1);
    }

    public static function sharedValidator(): ?SchemaValidator
    {
        return SchemaValidator::for(['title'])->rules([
            'title' => ['required', 'string', 'max:255'],
        ]);
    }
}

final class SdkFixtureProjection extends Model
{
    protected $guarded = [];
}
