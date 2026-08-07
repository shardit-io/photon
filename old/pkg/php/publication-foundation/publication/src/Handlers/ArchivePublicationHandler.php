<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Carbon\CarbonImmutable;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\ArchivePublication;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;

final class ArchivePublicationHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(ArchivePublication $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot archive missing publication [%s].',
                $command->aggregateId,
            ));
        }

        if ($aggregate->status() === PublicationStatus::ARCHIVED) {
            throw new \LogicException('Publication is already archived.');
        }

        if ($aggregate->currentPayload() === null) {
            throw new \LogicException('Draft-only publications cannot be archived before their first publish.');
        }

        if ($aggregate->draftAggregateVersion() !== null) {
            throw new \LogicException('Publish or discard the pending draft before archiving.');
        }

        $this->events->append(
            $this->guard->stampActor(new PublicationArchived(
                publicationId: $command->aggregateId,
                archivedAt: CarbonImmutable::now('UTC')->toIso8601String(),
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
