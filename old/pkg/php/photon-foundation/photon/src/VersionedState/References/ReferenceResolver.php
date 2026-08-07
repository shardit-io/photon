<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\TimeTravel\AsOfQuery;

/**
 * Resolves a Reference to its current target according to its Binding kind.
 *
 *  - Live              → Eloquent model fetched via ProjectionModelRegistry
 *                        (null when the projection is missing — dangling).
 *  - PinnedRevision    → target Aggregate replayed up to pinned version
 *                        (null when stream is empty, e.g. pre-creation pin).
 *  - PinnedTime        → target Aggregate replayed up to pinned timestamp
 *                        (null when no events satisfy the temporal filter).
 *  - Sample            → SampleManifest entry (null when missing).
 *
 * Replay-based resolution returns null when the post-replay aggregate
 * version is 0 — i.e. no events were applied — which collapses the
 * pre-creation, deleted-stream, and out-of-range pin cases into one
 * uniform "dangling" signal for callers.
 */
final class ReferenceResolver
{
    public function __construct(
        private readonly EventStore $eventStore,
        private readonly AsOfQuery $asOfQuery,
        private readonly AggregateRegistry $aggregates,
        private readonly ProjectionModelRegistry $projections,
        private readonly SampleManifest $sampleManifest,
    ) {}

    public function resolve(Reference $reference): mixed
    {
        return match ($reference->binding->kind) {
            BindingKind::Live => $this->resolveLive($reference),
            BindingKind::PinnedRevision => $this->resolvePinnedRevision($reference),
            BindingKind::PinnedTime => $this->resolvePinnedTime($reference),
            BindingKind::Sample => $this->resolveSample($reference),
        };
    }

    private function resolveLive(Reference $reference): mixed
    {
        if ($reference->targetAggregateType === null || $reference->targetAggregateId === null) {
            return null;
        }

        $modelClass = $this->projections->classFor($reference->targetAggregateType);
        if ($modelClass === null) {
            return null;
        }

        /** @var \Illuminate\Database\Eloquent\Model|null $instance */
        $instance = $modelClass::query()->find($reference->targetAggregateId);

        return $instance;
    }

    private function resolvePinnedRevision(Reference $reference): ?Aggregate
    {
        if ($reference->targetAggregateType === null || $reference->targetAggregateId === null) {
            return null;
        }

        $pinnedVersion = $reference->binding->pinnedAggregateVersion;
        if ($pinnedVersion === null) {
            return null;
        }

        $aggregate = $this->makeAggregate($reference->targetAggregateType);
        if ($aggregate === null) {
            return null;
        }

        // Pinned revision reads must replay the exact event prefix because
        // same-version correction/internal events are valid in this system.
        return $this->applyResolvedStream(
            $aggregate,
            $this->eventStore->loadStreamUpToVersion(
                $reference->targetAggregateType,
                $reference->targetAggregateId,
                $pinnedVersion,
            ),
        );
    }

    private function resolvePinnedTime(Reference $reference): ?Aggregate
    {
        if ($reference->targetAggregateType === null || $reference->targetAggregateId === null) {
            return null;
        }

        $pinnedTime = $reference->binding->pinnedTime;
        if ($pinnedTime === null) {
            return null;
        }

        return $this->asOfQuery->find(
            $reference->targetAggregateType,
            $reference->targetAggregateId,
            $pinnedTime,
        );
    }

    private function resolveSample(Reference $reference): mixed
    {
        $sampleId = $reference->binding->metadata['sample_id'] ?? null;
        if (! is_string($sampleId) || $sampleId === '') {
            return null;
        }

        return $this->sampleManifest->get($sampleId);
    }

    private function makeAggregate(string $aggregateType): ?Aggregate
    {
        $class = $this->aggregates->classFor($aggregateType);
        if ($class === null) {
            return null;
        }

        /** @var Aggregate $instance */
        $instance = new $class;

        return $instance;
    }

    private function applyResolvedStream(Aggregate $aggregate, iterable $stream): ?Aggregate
    {
        $applied = 0;
        foreach ($stream as $event) {
            $aggregate->apply($event);
            $applied++;
        }

        return $applied === 0 ? null : $aggregate;
    }
}
