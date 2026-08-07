<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\History\OrderedEventRowSource;

final class SnapshotHistoryLoader
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SnapshotStore $snapshots,
        private readonly ?OrderedEventRowSource $rows = null,
    ) {}

    /**
     * @return array{
     *   snapshot:?Snapshot,
     *   history:list<StoredEventEnvelope>,
     *   maxAggregateVersion:?int,
     *   coveredUntilAppendOrder:?int,
     *   coveredUntilRecordedAt:?DateTimeImmutable
     * }
     */
    public function loadCurrentSuffix(string $aggregateType, string $aggregateId): array
    {
        $snapshot = $this->snapshots->loadLatestValid($aggregateType, $aggregateId);
        $afterAppendOrder = $snapshot === null
            ? null
            : $this->coveredAppendOrder($aggregateType, $aggregateId, $snapshot);

        if ($this->rows !== null) {
            $rows = $snapshot === null
                ? $this->rows->streamAggregate($aggregateType, $aggregateId)
                : $this->rows->streamAggregateSnapshotSuffix(
                    $aggregateType,
                    $aggregateId,
                    $snapshot,
                    $afterAppendOrder,
                );

            $history = iterator_to_array($rows, false);

            return $this->payload($snapshot, $history, $afterAppendOrder);
        }

        $query = $this->connection()->table(EventStore::TABLE)
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('release_id');

        if ($snapshot !== null) {
            if ($afterAppendOrder !== null) {
                $query->where('append_order', '>', $afterAppendOrder);
            } else {
                $query->where(function ($query) use ($snapshot): void {
                    $query
                        ->where('aggregate_version', '>', $snapshot->atAggregateVersion)
                        ->orWhere(function ($query) use ($snapshot): void {
                            $query
                                ->where('aggregate_version', $snapshot->atAggregateVersion)
                                ->where('bumps_aggregate_version', false)
                                ->where(
                                    'recorded_at',
                                    '>',
                                    $this->formatTimestamp($snapshot->coveredUntilRecordedAt ?? $snapshot->createdAt),
                                );
                        });
                });
            }
        }

        $history = [];

        foreach ($query->orderBy('append_order')->cursor() as $row) {
            $history[] = StoredEventEnvelope::fromDatabaseRow($row);
        }

        return $this->payload($snapshot, $history, $afterAppendOrder);
    }

    private function coveredAppendOrder(string $aggregateType, string $aggregateId, Snapshot $snapshot): ?int
    {
        if ($snapshot->coveredUntilAppendOrder !== null) {
            return $snapshot->coveredUntilAppendOrder;
        }

        $appendOrder = $this->connection()->table('photon_event_write_guards')
            ->where('bumps_aggregate_version', true)
            ->where('guard_aggregate_type', $aggregateType)
            ->where('guard_aggregate_id', $aggregateId)
            ->where('guard_aggregate_version', $snapshot->atAggregateVersion)
            ->orderByDesc('append_order')
            ->value('append_order');

        return is_numeric($appendOrder) ? (int) $appendOrder : null;
    }

    /**
     * @param  list<StoredEventEnvelope>  $history
     * @return array{
     *   snapshot:?Snapshot,
     *   history:list<StoredEventEnvelope>,
     *   maxAggregateVersion:?int,
     *   coveredUntilAppendOrder:?int,
     *   coveredUntilRecordedAt:?DateTimeImmutable
     * }
     */
    private function payload(?Snapshot $snapshot, array $history, ?int $afterAppendOrder): array
    {
        $lastRow = $history === [] ? null : $history[array_key_last($history)];

        return [
            'snapshot' => $snapshot,
            'history' => $history,
            'maxAggregateVersion' => $history === []
                ? $snapshot?->atAggregateVersion
                : max(array_map(
                    static fn (StoredEventEnvelope $row): int => $row->aggregateVersion,
                    $history,
                )),
            'coveredUntilAppendOrder' => $lastRow?->appendOrder ?? $afterAppendOrder ?? $snapshot?->coveredUntilAppendOrder,
            'coveredUntilRecordedAt' => $lastRow?->recordedAt ?? $snapshot?->coveredUntilRecordedAt ?? $snapshot?->createdAt,
        ];
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
