<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\ProjectorRegistry;

final class DocumentBodyBackfillProjectionRepairer
{
    public function __construct(
        private readonly ProjectorContext $projectorContext,
        private readonly ProjectorRegistry $projectors,
    ) {}

    public function repair(DocumentBodyBackfillProjectionRepair $repair): void
    {
        $dispatch = new ProjectorDispatchContext(
            releaseId: null,
            aggregateType: DocumentBody::TYPE,
            aggregateId: $repair->aggregateId,
            aggregateVersion: $repair->aggregateVersion,
            recordedAt: $repair->recordedAt,
        );
        $event = DocumentBodyApplied::forLocale(
            $repair->locale,
            $repair->snapshotUrl,
            $repair->sizeBytes,
            $repair->checksum,
            eventId: $repair->eventId,
            metadata: new EventMetadata(
                correlationId: $repair->correlationId,
                bodyLocale: $repair->locale,
                isLegacy: $repair->isLegacy,
            ),
        );

        $this->projectorContext->dispatching($dispatch, function () use ($dispatch, $event): void {
            foreach ($this->projectors->all() as $projector) {
                if (! $projector->shouldProject($event, $dispatch)) {
                    continue;
                }

                $projector->on($event);
            }
        });
    }
}
