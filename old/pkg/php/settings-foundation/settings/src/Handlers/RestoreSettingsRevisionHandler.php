<?php

declare(strict_types=1);

namespace Init\Settings\Handlers;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\RestoreSettingsRevision;
use Init\Settings\Events\SettingsStateRestored;
use Init\Settings\Support\SettingsEventQuery;
use Init\Settings\Support\SettingsPayload;

final class RestoreSettingsRevisionHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly SettingsEventQuery $history,
    ) {}

    public function handle(RestoreSettingsRevision $command): void
    {
        $payload = $this->history->payloadAtEvent($command->aggregateId, $command->revisionEventId);

        $this->events->append(
            new SettingsStateRestored(
                settingsId: $command->aggregateId,
                revisionEventId: $command->revisionEventId,
                payload: SettingsPayload::normalize($payload),
                metadata: new EventMetadata(
                    restoredFrom: $command->revisionEventId,
                ),
            ),
            Settings::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
