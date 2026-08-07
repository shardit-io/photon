<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Carbon\CarbonImmutable;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Releases\PublicationMergeSurfaceProvider;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Publication\Support\PublicationPayload;

final class PublishPublicationHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly PublicationMergeSurfaceProvider $mergeSurfaceProvider,
    ) {}

    public function handle(PublishPublication $command): void
    {
        $actor = $this->guard->authorizeEntity(
            $this->aggregates->resolveEntityCode($command->aggregateId),
        );

        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish missing publication [%s].',
                $command->aggregateId,
            ));
        }

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                PublicationAggregate::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $resolution = $this->staleDrafts->resolve(PublicationAggregate::TYPE, $command->aggregateId);

        if ($resolution->requiresManualMerge()) {
            throw new StaleDraftMergeRequiredException($resolution);
        }

        $expectedVersion = $aggregate->version();

        if ($resolution->allowsAutoRebase() && $resolution->surface !== null) {
            $result = $this->mergeSurfaceProvider->autoRebase($resolution->surface);

            $this->events->append(
                $this->guard->stampActor(new DraftRebased(
                    aggregateId: $command->aggregateId,
                    releaseId: $resolution->releaseId,
                    slug: $result->slug,
                    draftPayload: $result->draftPayload,
                    rebasedToEventId: $result->rebasedToEventId,
                    draftChangedPaths: $result->draftChangedPaths,
                    releasedChangedPaths: $result->releasedChangedPaths,
                ), $actor),
                PublicationAggregate::TYPE,
                $command->aggregateId,
                $expectedVersion,
            );

            $aggregate = $this->aggregates->load($command->aggregateId);
            $expectedVersion = $aggregate->version();
        }

        $draftPayload = $aggregate->draftPayload() ?? $aggregate->currentPayload();

        if ($draftPayload === null) {
            throw new \LogicException('Cannot publish a publication without a payload.');
        }

        if ($aggregate->status() === PublicationStatus::ARCHIVED) {
            throw new \LogicException(sprintf(
                'Cannot publish archived publication [%s] without restoring it first.',
                $command->aggregateId,
            ));
        }

        $payload = PublicationPayload::merge($draftPayload, [
            'published_at' => $draftPayload['published_at'] ?? CarbonImmutable::now('UTC')->toIso8601String(),
            'slug' => $aggregate->slug(),
        ]);

        $this->events->append(
            $this->guard->stampActor(new PublicationPublished(
                publicationId: $command->aggregateId,
                payload: $payload,
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $expectedVersion,
        );
    }
}
