<?php

declare(strict_types=1);

namespace Init\Publication\Releases;

use DateTimeImmutable;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleasePublishDriver;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Publication\Support\PublicationPayload;

final class PublicationReleasePublishDriver implements ReleasePublishDriver
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry {
        if ($aggregate->aggregateType !== PublicationAggregate::TYPE) {
            throw new \LogicException(sprintf(
                'PublicationReleasePublishDriver cannot publish aggregate type [%s].',
                $aggregate->aggregateType,
            ));
        }

        $live = $this->aggregates->load($aggregate->aggregateId);
        $release = $this->aggregates->loadForRelease($aggregate->aggregateId, $releaseId);

        if (! $release->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish missing staged publication [%s] from release [%s].',
                $aggregate->aggregateId,
                $releaseId,
            ));
        }

        $payload = PublicationPayload::normalize(
            $release->draftPayload() ?? $release->currentPayload() ?? [],
        );
        PublicationPayload::assertProjectable($payload);
        $publishedAtIso = ($publishedAt ?? new DateTimeImmutable('now'))->format(DATE_ATOM);
        $payload = PublicationPayload::merge($payload, [
            'published_at' => $payload['published_at'] ?? $publishedAtIso,
        ]);
        $actor = $this->guard->authorizeEntity($release->entityCode());

        $slugConflict = PublicationProjection::liveQuery()
            ->where('entity_code', $release->entityCode())
            ->where('slug', $release->slug())
            ->whereKeyNot($aggregate->aggregateId)
            ->exists();

        if ($slugConflict) {
            throw new \LogicException(sprintf(
                'Publication slug [%s] is already used for entity [%s].',
                $release->slug(),
                $release->entityCode(),
            ));
        }

        $liveVersionBefore = $live->version();
        $this->events->append(
            $this->guard->stampActor(new PublicationLivePromoted(
                publicationId: $aggregate->aggregateId,
                entityCode: $release->entityCode(),
                slug: $release->slug(),
                payload: PublicationPayload::merge($payload, [
                    'slug' => $release->slug(),
                    'published_at' => $payload['published_at'] ?? $publishedAtIso,
                ]),
                releaseId: $releaseId,
            ), $actor),
            PublicationAggregate::TYPE,
            $aggregate->aggregateId,
            $liveVersionBefore,
        );

        $liveVersionAfter = $liveVersionBefore + 1;

        return new ReleasePublishManifestEntry(
            aggregateType: PublicationAggregate::TYPE,
            aggregateId: $aggregate->aggregateId,
            releaseVersion: $releaseVersion,
            liveVersionBefore: $liveVersionBefore,
            liveVersionAfter: $liveVersionAfter,
            summary: [
                'entity_code' => $release->entityCode(),
                'slug' => $release->slug(),
                'status' => $release->status()->value,
                'title' => PublicationPayload::title($payload),
            ],
        );
    }
}
