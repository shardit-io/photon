<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\RestorePublication;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;

final class RestorePublicationHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(RestorePublication $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot restore missing publication [%s].',
                $command->aggregateId,
            ));
        }

        if ($aggregate->status() !== PublicationStatus::ARCHIVED) {
            throw new \LogicException('Only archived publications can be restored.');
        }

        $restoredStatus = $aggregate->currentPayload() === null
            ? PublicationStatus::DRAFT
            : PublicationStatus::PUBLISHED;

        $this->events->append(
            $this->guard->stampActor(new PublicationRestored(
                publicationId: $command->aggregateId,
                restoredStatus: $restoredStatus->value,
                publishedAt: $aggregate->publishedAt(),
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
