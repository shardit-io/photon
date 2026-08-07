<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

final class SnapshotMaterializer
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SnapshotStore $snapshots,
        private readonly AggregateRegistry $aggregates,
        private readonly StoredEventHydrator $storedEventHydrator,
        private readonly ?SnapshotHistoryLoader $historyLoader = null,
        private readonly ?SnapshotCandidateStore $candidates = null,
    ) {}

    public function materialize(
        string $aggregateType,
        string $aggregateId,
        bool $candidateWasPreselected = false,
    ): SnapshotMaterializationResult
    {
        $aggregateClass = $this->aggregates->classFor($aggregateType);

        if ($aggregateClass === null) {
            return SnapshotMaterializationResult::skipped('aggregate_type_not_registered');
        }

        if (! is_subclass_of($aggregateClass, SnapshotCapable::class)) {
            return SnapshotMaterializationResult::skipped('snapshot_not_supported');
        }

        $storedStream = $this->historyLoader()->loadCurrentSuffix($aggregateType, $aggregateId);
        $maxAggregateVersion = $storedStream['maxAggregateVersion'];

        if ($maxAggregateVersion === null || $maxAggregateVersion <= 0) {
            return SnapshotMaterializationResult::skipped('aggregate_not_found');
        }

        if ($storedStream['history'] === []) {
            $this->clearCandidateIfPresent(
                $aggregateType,
                $aggregateId,
                $storedStream['coveredUntilAppendOrder'] ?? $storedStream['snapshot']?->coveredUntilAppendOrder,
                $storedStream['snapshot'] !== null,
                $candidateWasPreselected,
            );

            return SnapshotMaterializationResult::skipped('already_current');
        }

        /** @var Aggregate&SnapshotCapable $aggregate */
        $aggregate = $storedStream['snapshot'] !== null
            ? $aggregateClass::fromSnapshotPayload(
                $storedStream['snapshot']->payload,
                $storedStream['snapshot']->schemaVersion,
            )
            : new $aggregateClass;

        foreach ($storedStream['history'] as $row) {
            $aggregate->apply($this->storedEventHydrator->hydrate($row));
        }

        $this->snapshots->save(
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            atAggregateVersion: $maxAggregateVersion,
            payload: $aggregate->toSnapshotPayload(),
            schemaVersion: $aggregateClass::snapshotSchemaVersion(),
            createdAt: $this->recordedAtForAggregateVersionBoundary(
                $storedStream['history'],
                $storedStream['snapshot'],
                $maxAggregateVersion,
            ),
            coveredUntilAppendOrder: $storedStream['coveredUntilAppendOrder'],
            coveredUntilRecordedAt: $storedStream['coveredUntilRecordedAt'],
        );
        $this->clearCandidateIfPresent(
            $aggregateType,
            $aggregateId,
            $storedStream['coveredUntilAppendOrder'],
            $storedStream['snapshot'] !== null,
            $candidateWasPreselected,
        );

        return SnapshotMaterializationResult::created($maxAggregateVersion);
    }

    /**
     * @param  iterable<StoredEventEnvelope>  $history
     */
    private function recordedAtForAggregateVersionBoundary(
        iterable $history,
        ?Snapshot $snapshot,
        int $atAggregateVersion,
    ): ?DateTimeImmutable {
        foreach ($history as $row) {
            if ($row->aggregateVersion === $atAggregateVersion && $row->bumpsAggregateVersion) {
                return $row->recordedAt;
            }
        }

        if ($snapshot !== null && $snapshot->atAggregateVersion === $atAggregateVersion) {
            return $snapshot->createdAt;
        }

        return null;
    }

    private function connection(): ConnectionInterface
    {
        return $this->db;
    }

    private function historyLoader(): SnapshotHistoryLoader
    {
        return $this->historyLoader ?? new SnapshotHistoryLoader(
            $this->connection(),
            $this->snapshots,
        );
    }

    private function candidateStore(): SnapshotCandidateStore
    {
        return $this->candidates ?? new SnapshotCandidateStore($this->connection());
    }

    private function clearCandidateIfPresent(
        string $aggregateType,
        string $aggregateId,
        ?int $upToAppendOrder,
        bool $snapshotPreviouslyExisted,
        bool $candidateWasPreselected,
    ): void {
        if (
            ! $candidateWasPreselected
            && ! $snapshotPreviouslyExisted
            && ! $this->candidateStore()->hasCandidate($aggregateType, $aggregateId)
        ) {
            return;
        }

        $this->candidateStore()->clear(
            $aggregateType,
            $aggregateId,
            $upToAppendOrder,
        );
    }
}
