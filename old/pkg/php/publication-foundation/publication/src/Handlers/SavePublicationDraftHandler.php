<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Models\Publication as PublicationProjection;
use Init\Publication\Releases\PublicationMergeSurfaceProvider;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Publication\Support\PublicationPayload;

final class SavePublicationDraftHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationMutationGuard $guard,
        private readonly ReleaseMutationGuard $releaseGuard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly PublicationMergeSurfaceProvider $mergeSurfaceProvider,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
    ) {}

    public function handle(SavePublicationDraft $command): void
    {
        $aggregate = $command->releaseId === null
            ? $this->aggregates->load($command->aggregateId)
            : $this->aggregates->loadForRelease($command->aggregateId, $command->releaseId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot save a draft for missing publication [%s].',
                $command->aggregateId,
            ));
        }

        $actor = $command->releaseId === null
            ? $this->guard->authorizeEntity($this->aggregates->resolveEntityCode($command->aggregateId))
            : $this->guard->authorizeEntity($aggregate->entityCode());

        if ($aggregate->status() === PublicationStatus::ARCHIVED) {
            throw new \LogicException('Archived publications cannot accept draft updates.');
        }

        if (
            $command->releaseId === null
            && $aggregate->version() !== $command->expectedAggregateVersion
            && ! $this->canResolveStaleDraftAfterReleasePublish($aggregate, $command)
        ) {
            throw ConcurrencyException::between(
                PublicationAggregate::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        if ($command->releaseId !== null) {
            $this->releaseGuard->authorize();
            $projection = PublicationProjection::query()
                ->withReleasePlaceholders()
                ->find($command->aggregateId);
            $releasePayload = is_array($projection?->release_payload) ? $projection->release_payload : null;

            $activePreviewReleaseId = $releasePayload['release_id'] ?? null;

            if ($activePreviewReleaseId !== null && $activePreviewReleaseId !== $command->releaseId) {
                throw new \LogicException(sprintf(
                    'Cannot save release draft for publication [%s] without matching preview state for release [%s].',
                    $command->aggregateId,
                    $command->releaseId,
                ));
            }

            $releaseVersion = $this->releaseVersions->lockAndReadVersion(
                $command->releaseId,
                PublicationAggregate::TYPE,
                $command->aggregateId,
            );

            if ($releaseVersion !== $command->expectedAggregateVersion) {
                throw ConcurrencyException::between(
                    PublicationAggregate::TYPE,
                    $command->aggregateId,
                    $command->expectedAggregateVersion,
                    $releaseVersion,
                );
            }

            $payload = PublicationPayload::merge(
                PublicationPayload::normalize($aggregate->draftPayload() ?? $aggregate->currentPayload() ?? []),
                $command->payload,
            );
            PublicationPayload::assertProjectable($payload);
            $slug = $command->slug ?? $aggregate->slug();

            $this->assertSlugAvailable($command->aggregateId, $aggregate->entityCode(), $slug);

            $this->events->append(
                $this->guard->stampActor(new PublicationDraftSaved(
                    publicationId: $command->aggregateId,
                    slug: $slug,
                    payload: $payload,
                ), $actor),
                PublicationAggregate::TYPE,
                $command->aggregateId,
                $releaseVersion,
                new AppendContext(releaseId: $command->releaseId),
            );

            return;
        }

        $submittedPayload = PublicationPayload::normalize($command->payload);
        $preResolutionPayload = PublicationPayload::normalize(
            $aggregate->draftPayload() ?? $aggregate->currentPayload() ?? [],
        );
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

        $basePayload = PublicationPayload::normalize($aggregate->draftPayload() ?? $aggregate->currentPayload() ?? []);
        $payload = $resolution->allowsAutoRebase()
            ? $this->applySubmittedDelta($preResolutionPayload, $submittedPayload, $basePayload)
            : PublicationPayload::merge($basePayload, $command->payload);
        PublicationPayload::assertProjectable($payload);
        $slug = $command->slug ?? $aggregate->slug();

        $this->assertSlugAvailable($command->aggregateId, $aggregate->entityCode(), $slug);

        $this->events->append(
            $this->guard->stampActor(new PublicationDraftSaved(
                publicationId: $command->aggregateId,
                slug: $slug,
                payload: $payload,
            ), $actor),
            PublicationAggregate::TYPE,
            $command->aggregateId,
            $expectedVersion,
        );
    }

    private function assertSlugAvailable(string $aggregateId, string $entityCode, string $slug): void
    {
        $slugInUse = PublicationProjection::liveQuery()
            ->where('entity_code', $entityCode)
            ->where('slug', $slug)
            ->whereKeyNot($aggregateId)
            ->exists();

        if (! $slugInUse) {
            return;
        }

        throw new \LogicException(sprintf(
            'Publication slug [%s] is already used for entity [%s].',
            $slug,
            $entityCode,
        ));
    }

    private function canResolveStaleDraftAfterReleasePublish(
        PublicationAggregate $aggregate,
        SavePublicationDraft $command,
    ): bool {
        return $aggregate->draftStaleSince() !== null
            && $aggregate->draftAggregateVersion() === $command->expectedAggregateVersion;
    }

    /**
     * Preserve only the user's real edits when a stale draft has already been rebased.
     *
     * @param  array<string, mixed>  $baseline
     * @param  array<string, mixed>  $submitted
     * @param  array<string, mixed>  $rebased
     * @return array<string, mixed>
     */
    private function applySubmittedDelta(array $baseline, array $submitted, array $rebased): array
    {
        $resolved = $rebased;

        foreach ($this->changedPaths($baseline, $submitted) as $path) {
            $this->setByPath($resolved, $path, $this->getByPath($submitted, $path));
        }

        return PublicationPayload::normalize($resolved);
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return list<string>
     */
    private function changedPaths(array $left, array $right, string $prefix = ''): array
    {
        $paths = [];
        $keys = array_values(array_unique([...array_keys($left), ...array_keys($right)]));

        foreach ($keys as $key) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            $leftValue = $left[$key] ?? null;
            $rightValue = $right[$key] ?? null;

            if (
                is_array($leftValue)
                && is_array($rightValue)
                && ! array_is_list($leftValue)
                && ! array_is_list($rightValue)
            ) {
                $paths = [...$paths, ...$this->changedPaths($leftValue, $rightValue, $path)];

                continue;
            }

            if ($leftValue !== $rightValue) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function getByPath(array $payload, string $path): mixed
    {
        $segments = explode('.', $path);
        $cursor = $payload;

        foreach ($segments as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function setByPath(array &$payload, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $lastIndex = array_key_last($segments);
        $cursor = &$payload;

        foreach ($segments as $index => $segment) {
            if ($index === $lastIndex) {
                $cursor[$segment] = $value;

                return;
            }

            if (! isset($cursor[$segment]) || ! is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }
    }
}
