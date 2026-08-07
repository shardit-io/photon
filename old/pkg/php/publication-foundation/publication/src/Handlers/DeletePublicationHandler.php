<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Carbon\CarbonImmutable;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\DeletePublication;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;

final class DeletePublicationHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(DeletePublication $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot delete missing publication [%s].',
                $command->aggregateId,
            ));
        }

        $this->events->append(
            $this->guard->stampActor(new PublicationDeleted(
                publicationId: $command->aggregateId,
                deletedAt: CarbonImmutable::now('UTC')->toIso8601String(),
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
