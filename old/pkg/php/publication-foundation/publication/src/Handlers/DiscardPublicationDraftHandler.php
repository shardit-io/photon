<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\DiscardPublicationDraft;
use Init\Publication\Events\PublicationDraftDiscarded;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;

final class DiscardPublicationDraftHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(DiscardPublicationDraft $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot discard a draft for missing publication [%s].',
                $command->aggregateId,
            ));
        }

        if ($aggregate->draftPayload() === null) {
            throw new \LogicException('Publication does not have a draft to discard.');
        }

        $this->events->append(
            $this->guard->stampActor(new PublicationDraftDiscarded(
                publicationId: $command->aggregateId,
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
