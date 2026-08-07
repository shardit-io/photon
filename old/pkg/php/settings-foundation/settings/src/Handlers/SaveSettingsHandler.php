<?php

declare(strict_types=1);

namespace Init\Settings\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\SaveSettings;
use Init\Settings\Events\SettingsSaved;
use Init\Settings\Support\SettingsPayload;

final class SaveSettingsHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(SaveSettings $command): void
    {
        $payload = SettingsPayload::normalize($command->payload);

        $this->events->append(
            new SettingsSaved(
                settingsId: $command->aggregateId,
                payload: $payload,
            ),
            Settings::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
