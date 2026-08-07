<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Publication\Support\PublicationPayload;

final class CreatePublicationHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(CreatePublication $command): string
    {
        $actor = $this->guard->authorize('publications.'.$command->entityCode);

        if (! PublicationEntityRegistry::hasEntity($command->entityCode)) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown publication entity code [%s].',
                $command->entityCode,
            ));
        }

        $aggregate = $this->aggregates->load($command->aggregateId);

        if ($aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Publication [%s] already exists.',
                $command->aggregateId,
            ));
        }

        $slugInUse = PublicationProjection::liveQuery()
            ->where('entity_code', $command->entityCode)
            ->where('slug', $command->slug)
            ->exists();

        if ($slugInUse) {
            throw new \LogicException(sprintf(
                'Publication slug [%s] is already used for entity [%s].',
                $command->slug,
                $command->entityCode,
            ));
        }

        $payload = PublicationPayload::normalize($command->payload);
        PublicationPayload::assertProjectable($payload);

        $this->events->append(
            $this->guard->stampActor(new PublicationCreated(
                publicationId: $command->aggregateId,
                entityCode: $command->entityCode,
                slug: $command->slug,
                payload: $payload,
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );

        return $command->aggregateId;
    }
}
