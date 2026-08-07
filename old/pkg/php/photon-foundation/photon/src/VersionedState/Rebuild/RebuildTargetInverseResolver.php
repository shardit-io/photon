<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Operations\InverseEventDescriptor;
use Init\Photon\VersionedState\Operations\ResolvesOperationInverses;
use Init\Photon\VersionedState\Rebuild\Events\RebuildTargetSwitched;

final class RebuildTargetInverseResolver implements ResolvesOperationInverses
{
    public function supports(string $aggregateType, Event $event): bool
    {
        return $aggregateType === OperationalGuards::LIVE_TARGET_AGGREGATE_TYPE
            && $event instanceof RebuildTargetSwitched;
    }

    public function describe(
        string $aggregateType,
        string $aggregateId,
        Event $event,
        ?Aggregate $before,
        int $sourceAggregateVersion,
    ): array {
        if (! $event instanceof RebuildTargetSwitched) {
            return [];
        }

        return [
            new InverseEventDescriptor(
                aggregateType: $aggregateType,
                aggregateId: $aggregateId,
                eventType: RebuildTargetSwitched::class,
                payload: [
                    'projectionType' => $event->projectionType,
                    'fromTarget' => $event->toTarget,
                    'toTarget' => $event->fromTarget,
                    'switchedAt' => $event->switchedAt->format(DATE_ATOM),
                ],
                sourceEventId: $event->eventId,
                sourceAggregateVersion: $sourceAggregateVersion,
            ),
        ];
    }
}
