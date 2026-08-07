<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Releases\PublicationMergeSurfaceProvider;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;

final class ResolvePublicationDraftConflictHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly PublicationMergeSurfaceProvider $mergeSurfaceProvider,
    ) {}

    public function handle(ResolvePublicationDraftConflict $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                PublicationAggregate::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $resolution = $this->staleDrafts->resolve(PublicationAggregate::TYPE, $command->aggregateId);

        if (! $resolution->requiresManualMerge() || $resolution->surface === null) {
            throw new \LogicException(sprintf(
                'Publication [%s] does not require manual stale-draft resolution.',
                $command->aggregateId,
            ));
        }

        $result = $this->mergeSurfaceProvider->resolveManual($resolution->surface, $command->fieldSelections);

        $this->events->append(
            $this->guard->stampActor(new DraftConflictResolved(
                aggregateId: $command->aggregateId,
                releaseId: $resolution->releaseId,
                slug: $result->slug,
                draftPayload: $result->draftPayload,
                rebasedToEventId: $result->rebasedToEventId,
                draftChangedPaths: $result->draftChangedPaths,
                releasedChangedPaths: $result->releasedChangedPaths,
                fieldSelections: $result->fieldSelections,
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $aggregate->version(),
        );
    }
}
