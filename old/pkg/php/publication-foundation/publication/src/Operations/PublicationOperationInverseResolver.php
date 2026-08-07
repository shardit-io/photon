<?php

declare(strict_types=1);

namespace Init\Publication\Operations;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Operations\InverseEventDescriptor;
use Init\Photon\VersionedState\Operations\ResolvesOperationInverses;
use Init\Publication\Aggregates\Publication;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Events\PublicationStateRestored;

final class PublicationOperationInverseResolver implements ResolvesOperationInverses
{
    public function supports(string $aggregateType, Event $event): bool
    {
        if ($aggregateType !== Publication::TYPE) {
            return false;
        }

        return $event instanceof PublicationCreated
            || $event instanceof PublicationPublished
            || $event instanceof PublicationArchived
            || $event instanceof PublicationRestored
            || $event instanceof PublicationDeleted;
    }

    public function describe(
        string $aggregateType,
        string $aggregateId,
        Event $event,
        ?Aggregate $before,
        int $sourceAggregateVersion,
    ): array {
        $snapshot = $before instanceof Publication
            ? $before->toSnapshotPayload()
            : [
                'publication_id' => $aggregateId,
                'exists' => false,
            ];

        return [
            new InverseEventDescriptor(
                aggregateType: $aggregateType,
                aggregateId: $aggregateId,
                eventType: PublicationStateRestored::class,
                payload: [
                    'publicationId' => $aggregateId,
                    'snapshot' => $snapshot,
                ],
                sourceEventId: $event->eventId,
                sourceAggregateVersion: $sourceAggregateVersion,
            ),
        ];
    }
}
