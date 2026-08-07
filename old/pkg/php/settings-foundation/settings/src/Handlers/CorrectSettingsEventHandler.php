<?php

declare(strict_types=1);

namespace Init\Settings\Handlers;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\CorrectSettingsEvent;
use Init\Settings\Events\SettingsCorrected;
use Init\Settings\Support\SettingsEventQuery;
use Init\Settings\Support\SettingsPayload;

final class CorrectSettingsEventHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly SettingsEventQuery $history,
    ) {}

    public function handle(CorrectSettingsEvent $command): void
    {
        $target = $this->history->correctionTarget($command->aggregateId, $command->correctedEventId);

        if ($target === null) {
            throw new \LogicException(sprintf(
                'Cannot correct missing settings event [%s].',
                $command->correctedEventId,
            ));
        }

        $event = new SettingsCorrected(
            settingsId: $command->aggregateId,
            correctedEventId: $command->correctedEventId,
            correctedEventType: (string) $target->event_type,
            correctedAggregateVersion: (int) $target->aggregate_version,
            replacementPayload: SettingsPayload::normalize($command->replacementPayload),
            reason: $command->reason,
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: $command->correctedEventId,
            ),
        );

        $this->events->append(
            $event,
            Settings::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
