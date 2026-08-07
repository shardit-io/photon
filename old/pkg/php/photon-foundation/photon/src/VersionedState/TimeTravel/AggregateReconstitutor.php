<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\TimeTravel;

use DateTimeImmutable;
use DateTimeZone;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Snapshot;
use Init\Photon\VersionedState\SnapshotCapable;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;

final class AggregateReconstitutor
{
    public function __construct(
        private readonly StoredEventHydrator $storedEventHydrator,
        private readonly AggregateRegistry $aggregates,
        private readonly EventStore $events,
    ) {}

    public function findCurrent(string $aggregateType, string $aggregateId): ?Aggregate
    {
        return $this->reconstituteCurrent($aggregateType, $aggregateId)?->aggregate;
    }

    public function findAt(string $aggregateType, string $aggregateId, DateTimeImmutable $timestamp): ?Aggregate
    {
        return $this->reconstituteAt($aggregateType, $aggregateId, $timestamp)?->aggregate;
    }

    public function reconstituteAsOf(string $aggregateType, string $aggregateId, DateTimeImmutable $timestamp): ?AggregateReconstitution
    {
        return $this->reconstituteAt($aggregateType, $aggregateId, $timestamp);
    }

    public function reconstituteCurrent(string $aggregateType, string $aggregateId): ?AggregateReconstitution
    {
        return $this->reconstituteAt($aggregateType, $aggregateId, new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }

    public function reconstituteAt(string $aggregateType, string $aggregateId, DateTimeImmutable $timestamp): ?AggregateReconstitution
    {
        return $this->reconstituteManyAt($aggregateType, [$aggregateId], $timestamp)[$aggregateId] ?? null;
    }

    /**
     * @param  list<string>  $aggregateIds
     * @return array<string, AggregateReconstitution>
     */
    public function reconstituteManyAt(string $aggregateType, array $aggregateIds, DateTimeImmutable $timestamp): array
    {
        $aggregateClass = $this->aggregates->classFor($aggregateType);

        if ($aggregateClass === null) {
            return [];
        }

        $streams = $this->events->loadStoredStreamsFromSnapshotAt(
            $aggregateType,
            $aggregateIds,
            $timestamp,
        );
        $reconstitutions = [];

        foreach ($streams as $aggregateId => $stream) {
            $snapshot = $stream['snapshot'];
            $history = $stream['history'];
            $aggregate = $this->makeAggregate($aggregateClass, $snapshot);
            $replayedHistory = [];

            foreach ($history as $event) {
                if (! $this->shouldReplayEvent($event, $snapshot)) {
                    continue;
                }

                $aggregate->apply($this->storedEventHydrator->hydrate($event));
                $replayedHistory[] = $event;
            }

            if ($snapshot === null && $replayedHistory === []) {
                continue;
            }

            $reconstitutions[$aggregateId] = new AggregateReconstitution(
                aggregate: $aggregate,
                history: $history,
                replayedHistory: $replayedHistory,
                maxAggregateVersion: $stream['maxAggregateVersion'],
            );
        }

        return $reconstitutions;
    }

    /**
     * @param  class-string<Aggregate>  $aggregateClass
     */
    private function makeAggregate(string $aggregateClass, ?Snapshot $snapshot): Aggregate
    {
        if ($snapshot !== null && is_subclass_of($aggregateClass, SnapshotCapable::class)) {
            /** @var Aggregate $aggregate */
            $aggregate = $aggregateClass::fromSnapshotPayload($snapshot->payload, $snapshot->schemaVersion);

            return $aggregate;
        }

        /** @var Aggregate $aggregate */
        $aggregate = new $aggregateClass;

        return $aggregate;
    }

    private function shouldReplayEvent(StoredEventEnvelope $event, ?Snapshot $snapshot): bool
    {
        if ($snapshot === null) {
            return true;
        }

        if ($snapshot->coveredUntilAppendOrder !== null) {
            return $event->appendOrder > $snapshot->coveredUntilAppendOrder;
        }

        if ($event->aggregateVersion > $snapshot->atAggregateVersion) {
            return true;
        }

        return $event->aggregateVersion === $snapshot->atAggregateVersion
            && $event->recordedAt > ($snapshot->coveredUntilRecordedAt ?? $snapshot->createdAt);
    }
}
