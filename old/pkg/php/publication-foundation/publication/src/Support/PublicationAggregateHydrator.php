<?php

declare(strict_types=1);

namespace Init\Publication\Support;

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\TimeTravel\AsOfQuery;
use Init\Publication\Aggregates\Publication;
use Init\Publication\Events\PublicationCorrected;

final class PublicationAggregateHydrator
{
    public function __construct(
        private readonly EventStore $events,
        private readonly AsOfQuery $asOfQuery,
    ) {}

    public function load(string $aggregateId): Publication
    {
        return Publication::rehydrate(
            $this->events->loadStreamFromSnapshot(Publication::TYPE, $aggregateId),
        );
    }

    public function loadForRelease(string $aggregateId, string $releaseId): Publication
    {
        $aggregate = $this->load($aggregateId);

        foreach ($this->events->loadReleaseStream($releaseId, Publication::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public function loadAsOf(string $aggregateId, \DateTimeImmutable $timestamp): Publication
    {
        $aggregate = $this->asOfQuery->find(Publication::TYPE, $aggregateId, $timestamp);

        return $aggregate instanceof Publication ? $aggregate : new Publication;
    }

    public function resolveEntityCode(string $aggregateId): ?string
    {
        $entityCode = DB::table('publication_entity_scopes')
            ->where('publication_id', $aggregateId)
            ->value('entity_code');

        return is_string($entityCode) && $entityCode !== '' ? $entityCode : null;
    }

    public function loadForCorrection(string $aggregateId, int $targetAggregateVersion): Publication
    {
        $latestSnapshotVersion = DB::table(SnapshotStore::TABLE)
            ->where('aggregate_type', Publication::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('invalidated_at')
            ->max('at_aggregate_version');

        if ($latestSnapshotVersion !== null && $targetAggregateVersion <= (int) $latestSnapshotVersion) {
            return Publication::reconstitute(
                $this->events->loadStream(Publication::TYPE, $aggregateId),
            );
        }

        return Publication::rehydrate(
            $this->events->loadStreamFromSnapshot(Publication::TYPE, $aggregateId),
        );
    }

    public function previewCorrection(
        string $aggregateId,
        int $targetAggregateVersion,
        PublicationCorrected $correction,
    ): Publication {
        $latestSnapshotVersion = DB::table(SnapshotStore::TABLE)
            ->where('aggregate_type', Publication::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('invalidated_at')
            ->max('at_aggregate_version');

        if ($latestSnapshotVersion !== null && $targetAggregateVersion <= (int) $latestSnapshotVersion) {
            return Publication::previewCorrectionFromHistory(
                $this->events->loadStream(Publication::TYPE, $aggregateId),
                $correction,
            );
        }

        $aggregate = Publication::rehydrate(
            $this->events->loadStreamFromSnapshot(Publication::TYPE, $aggregateId),
        );
        $aggregate->apply($correction);

        return $aggregate;
    }

    public function loadUpToEvent(string $aggregateId, string $eventId): Publication
    {
        $targetVersion = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Publication::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('release_id')
            ->where('event_id', $eventId)
            ->value('aggregate_version');

        if ($targetVersion === null) {
            return new Publication;
        }

        $latestSnapshot = DB::table(SnapshotStore::TABLE)
            ->where('aggregate_type', Publication::TYPE)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('invalidated_at')
            ->orderByDesc('at_aggregate_version')
            ->first(['payload', 'schema_version', 'at_aggregate_version']);

        $hydrateFromFullStream = $latestSnapshot !== null
            && (int) $targetVersion <= (int) $latestSnapshot->at_aggregate_version;

        if ($hydrateFromFullStream) {
            return Publication::reconstituteLinearized(
                $this->events->loadStream(Publication::TYPE, $aggregateId),
                $eventId,
            );
        }

        $hydrated = $this->events->loadStreamFromSnapshot(Publication::TYPE, $aggregateId);
        $aggregate = $hydrated->snapshot === null
            ? new Publication
            : Publication::fromSnapshotPayload($hydrated->snapshot->payload, $hydrated->snapshot->schemaVersion);

        foreach ($hydrated->events as $event) {
            $aggregate->apply($event);

            if ($event->eventId === $eventId) {
                break;
            }
        }

        return $aggregate;
    }

    public function loadUpToEventWithoutSnapshot(string $aggregateId, string $eventId): Publication
    {
        $aggregate = new Publication;

        foreach ($this->events->loadStream(Publication::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);

            if ($event->eventId === $eventId) {
                break;
            }
        }

        return $aggregate;
    }
}
