<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Illuminate\Auth\Access\AuthorizationException;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\RestoreFromRevision;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationEventQuery;
use Init\Publication\Support\PublicationMutationGuard;

final class RestoreFromRevisionHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationEventQuery $history,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(RestoreFromRevision $command): void
    {
        $entityCode = $this->aggregates->resolveEntityCode($command->aggregateId);

        if (! is_string($entityCode) || $entityCode === '') {
            $this->guard->authorize();

            throw new AuthorizationException('You are not allowed to manage publications.');
        }

        $actor = $this->guard->authorizeEntity($entityCode);
        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new AuthorizationException('You are not allowed to manage publications.');
        }

        $availability = $this->history->restoreAvailability(
            $command->aggregateId,
            $command->revisionEventId,
            $aggregate,
        );

        if (! $availability['is_restorable']) {
            throw new \LogicException($availability['restore_block_reason']
                ?? sprintf('Publication event [%s] is not a restorable revision.', $command->revisionEventId));
        }

        $metadata = new EventMetadata(restoredFrom: $command->revisionEventId);

        $event = match ($availability['restore_surface']) {
            'published' => new PublicationPublished(
                publicationId: $command->aggregateId,
                payload: array_replace(
                    $availability['payload'] ?? [],
                    ['slug' => (string) ($availability['slug'] ?? $aggregate->slug())],
                ),
                metadata: $metadata,
            ),
            default => new PublicationDraftSaved(
                publicationId: $command->aggregateId,
                slug: (string) ($availability['slug'] ?? ''),
                payload: $availability['payload'] ?? [],
                metadata: $metadata,
            ),
        };

        $this->events->append(
            $this->guard->stampActor($event, $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
