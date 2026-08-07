<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationCorrectionCache;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Publication\Support\PublicationPayload;

final class CorrectPublicationEventHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationCorrectionCache $corrections,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(CorrectPublicationEvent $command): void
    {
        $currentEntityCode = $this->aggregates->resolveEntityCode($command->aggregateId);
        $actor = $this->guard->authorizeEntity($currentEntityCode);

        $target = app(PublicationEventQuery::class)->correctionTarget(
            $command->aggregateId,
            $command->correctedEventId,
        );

        if ($target === null) {
            throw new \LogicException(sprintf(
                'Cannot correct missing publication event [%s].',
                $command->correctedEventId,
            ));
        }

        $targetType = (string) $target->event_type;
        $targetAggregateVersion = (int) $target->aggregate_version;

        if ($targetType === PublicationCorrected::class) {
            throw new \LogicException('Publication correction events cannot target another correction event.');
        }

        if (! in_array($targetType, PublicationEventQuery::CORRECTABLE_EVENT_TYPES, true)) {
            throw new \LogicException(sprintf(
                'Publication correction targets must be one of: %s.',
                implode(', ', array_map('class_basename', PublicationEventQuery::CORRECTABLE_EVENT_TYPES)),
            ));
        }

        $correction = new PublicationCorrected(
            publicationId: $command->aggregateId,
            correctedEventId: $command->correctedEventId,
            correctedEventType: $targetType,
            replacementPayload: $command->replacementPayload,
            reason: $command->reason,
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: $command->correctedEventId,
            ),
        );
        $corrected = $this->aggregates->previewCorrection(
            $command->aggregateId,
            $targetAggregateVersion,
            $correction,
        );
        $this->assertCorrectionKeepsPublicationValid($command, $corrected);

        if ($corrected->entityCode() !== $currentEntityCode) {
            $this->guard->authorizeEntity($corrected->entityCode());
        }

        $this->corrections->remember($correction->eventId, $corrected);

        $this->events->append(
            $this->guard->stampActor($correction, $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }

    private function assertCorrectionKeepsPublicationValid(
        CorrectPublicationEvent $command,
        PublicationAggregate $corrected,
    ): void {
        if (! PublicationEntityRegistry::hasEntity($corrected->entityCode())) {
            throw new \LogicException(sprintf(
                'Unknown publication entity code [%s].',
                $corrected->entityCode(),
            ));
        }

        $slugConflict = PublicationProjection::liveQuery()
            ->where('entity_code', $corrected->entityCode())
            ->where('slug', $corrected->slug())
            ->whereKeyNot($command->aggregateId)
            ->exists();

        if ($slugConflict) {
            throw new \LogicException(sprintf(
                'Publication slug [%s] is already used for entity [%s].',
                $corrected->slug(),
                $corrected->entityCode(),
            ));
        }

        $visiblePayload = $corrected->visiblePayload();

        if ($visiblePayload !== null) {
            PublicationPayload::assertProjectable($visiblePayload);
        }
    }
}
