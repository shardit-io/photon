<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

final class RecordsProfileEvent extends Command
{
    public function __construct(public readonly string $profileId)
    {
        parent::__construct(0);
    }
}

final class NoOpProfileCommand extends Command
{
    public function __construct()
    {
        parent::__construct(null);
    }
}

final class ProfileEventRecorded extends Event
{
    public function __construct(
        public readonly string $profileId,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class RecordsProfileEventHandler
{
    public function __construct(private readonly EventStore $events) {}

    public function handle(RecordsProfileEvent $command): void
    {
        $this->events->append(new ProfileEventRecorded($command->profileId), 'guarded_profile', $command->profileId, 0);
    }
}

final class NoOpProfileCommandHandler
{
    public function handle(NoOpProfileCommand $command): void {}
}

it('does not leak the previous command token into a later no-op dispatch', function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileEventRecorded::class);

    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(RecordsProfileEvent::class, RecordsProfileEventHandler::class);
    $bus->register(NoOpProfileCommand::class, NoOpProfileCommandHandler::class);

    $profileId = (string) Str::uuid7();
    DispatchCommand::run(new RecordsProfileEvent($profileId));
    $recordedToken = DispatchCommand::lastRecordedEventId();

    expect($recordedToken)->not->toBeNull();

    DispatchCommand::run(new NoOpProfileCommand);

    expect(DispatchCommand::lastRecordedEventId())->toBeNull();
});
