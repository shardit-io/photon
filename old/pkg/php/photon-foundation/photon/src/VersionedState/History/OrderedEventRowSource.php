<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\History;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Audit\AuditActorFilter;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Snapshot;
use Init\Photon\VersionedState\StoredEventEnvelope;

final class OrderedEventRowSource
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly PartitionManager $partitions,
    ) {}

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamAggregate(string $aggregateType, string $aggregateId): iterable
    {
        return $this->streamEnvelopes([
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'release_scope' => 'null',
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamAggregateUpToVersion(string $aggregateType, string $aggregateId, int $upToVersion): iterable
    {
        return $this->streamEnvelopes([
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'release_scope' => 'null',
            'aggregate_version_lte' => $upToVersion,
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamAggregateSnapshotSuffix(
        string $aggregateType,
        string $aggregateId,
        Snapshot $snapshot,
        ?int $afterAppendOrder = null,
    ): iterable {
        $rows = [];
        $recordedAfter = $this->formatTimestamp($snapshot->coveredUntilRecordedAt ?? $snapshot->createdAt);
        $filters = [
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'release_scope' => 'null',
        ];

        if ($afterAppendOrder !== null) {
            $filters['append_order_gt'] = $afterAppendOrder;
        } else {
            $filters['aggregate_version_gte'] = $snapshot->atAggregateVersion;
        }

        foreach ($this->partitions->matchingArchivedPartitions($filters) as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                if (! $this->rowMatches($archivedRow, $filters)) {
                    continue;
                }

                $envelope = StoredEventEnvelope::fromDatabaseRow((object) $archivedRow);

                if ($afterAppendOrder === null && ! $this->isAfterSnapshotBoundary($envelope, $snapshot)) {
                    continue;
                }

                $rows[] = $envelope;
            }
        }

        $query = $this->db->table('photon_events')
            ->where('aggregate_type', $aggregateType)
            ->where('aggregate_id', $aggregateId)
            ->whereNull('release_id');

        if ($afterAppendOrder !== null) {
            $query->where('append_order', '>', $afterAppendOrder);
        } else {
            $query->where(function ($query) use ($snapshot, $recordedAfter): void {
                $query
                    ->where('aggregate_version', '>', $snapshot->atAggregateVersion)
                    ->orWhere(function ($query) use ($snapshot, $recordedAfter): void {
                        $query
                            ->where('aggregate_version', $snapshot->atAggregateVersion)
                            ->where('bumps_aggregate_version', false)
                            ->where('recorded_at', '>', $recordedAfter);
                    });
            });
        }

        foreach ($query->orderBy('append_order')->cursor() as $row) {
            $rows[] = StoredEventEnvelope::fromDatabaseRow($row);
        }

        usort($rows, static fn (StoredEventEnvelope $left, StoredEventEnvelope $right): int => $left->appendOrder <=> $right->appendOrder);

        foreach ($rows as $row) {
            yield $row;
        }
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamAggregateUpToTime(
        string $aggregateType,
        string $aggregateId,
        DateTimeImmutable $upToTime,
        ?int $afterAggregateVersion = null,
    ): iterable {
        yield from (
            $this->streamAggregatesUpToTime(
                $aggregateType,
                [$aggregateId],
                $upToTime,
                $afterAggregateVersion === null ? [] : [$aggregateId => $afterAggregateVersion],
            )[$aggregateId] ?? []
        );
    }

    public function maxAggregateVersionUpToTime(
        string $aggregateType,
        string $aggregateId,
        DateTimeImmutable $upToTime,
    ): ?int {
        return $this->maxAggregateVersionsUpToTime($aggregateType, [$aggregateId], $upToTime)[$aggregateId] ?? null;
    }

    /**
     * @param  list<string>  $aggregateIds
     * @param  array<string, int>  $afterAggregateVersions
     * @return array<string, list<StoredEventEnvelope>>
     */
    public function streamAggregatesUpToTime(
        string $aggregateType,
        array $aggregateIds,
        DateTimeImmutable $upToTime,
        array $afterAggregateVersions = [],
    ): array {
        $aggregateIds = $this->normalizeAggregateIds($aggregateIds);

        if ($aggregateIds === []) {
            return [];
        }

        $ordinaryRows = $this->ordinaryRowsUpToTime(
            $aggregateType,
            $aggregateIds,
            $upToTime,
            $afterAggregateVersions,
        );
        $lateCorrections = $this->lateCorrectionRowsUpToTime(
            $aggregateType,
            $aggregateIds,
            $upToTime,
            $afterAggregateVersions,
            $ordinaryRows,
        );
        $merged = [];

        foreach ($aggregateIds as $aggregateId) {
            $merged[$aggregateId] = iterator_to_array(
                $this->mergeOrderedRows(
                    $ordinaryRows[$aggregateId] ?? [],
                    $lateCorrections[$aggregateId] ?? [],
                ),
                false,
            );
        }

        return $merged;
    }

    /**
     * @param  list<string>  $aggregateIds
     * @return array<string, int>
     */
    public function maxAggregateVersionsUpToTime(
        string $aggregateType,
        array $aggregateIds,
        DateTimeImmutable $upToTime,
    ): array {
        $aggregateIds = $this->normalizeAggregateIds($aggregateIds);

        if ($aggregateIds === []) {
            return [];
        }

        $maxVersions = [];
        $filters = [
            'aggregate_type' => $aggregateType,
            'aggregate_ids_in' => $aggregateIds,
            'release_scope' => 'null',
            'effective_at_lte' => $upToTime,
        ];

        foreach (
            $this->db->table('photon_events')
                ->selectRaw('aggregate_id, MAX(aggregate_version) as max_aggregate_version')
                ->where('aggregate_type', $aggregateType)
                ->whereIn('aggregate_id', $aggregateIds)
                ->whereNull('release_id')
                ->where('effective_at', '<=', $this->formatTimestamp($upToTime))
                ->groupBy('aggregate_id')
                ->get() as $row
        ) {
            $aggregateId = trim((string) ($row->aggregate_id ?? ''));

            if ($aggregateId === '' || ! is_numeric($row->max_aggregate_version ?? null)) {
                continue;
            }

            $maxVersions[$aggregateId] = (int) $row->max_aggregate_version;
        }

        foreach ($this->partitions->matchingArchivedPartitions($filters) as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                if (! $this->rowMatches($archivedRow, $filters)) {
                    continue;
                }

                $aggregateId = trim((string) ($archivedRow['aggregate_id'] ?? ''));

                if ($aggregateId === '') {
                    continue;
                }

                $maxVersions[$aggregateId] = max(
                    $maxVersions[$aggregateId] ?? 0,
                    (int) ($archivedRow['aggregate_version'] ?? 0),
                );
            }
        }

        return $maxVersions;
    }

    /**
     * @return list<string>
     */
    public function aggregateIdsUpToTimePage(
        string $aggregateType,
        DateTimeImmutable $upToTime,
        int $limit,
        ?string $afterAggregateId,
    ): array {
        $pageLimit = max(1, $limit);

        return $this->mergeAggregateIdPages(
            $this->liveAggregateIdsUpToTimePage($aggregateType, $upToTime, $pageLimit, $afterAggregateId),
            $this->archivedAggregateIdsUpToTimePage($aggregateType, $upToTime, $pageLimit, $afterAggregateId),
            $pageLimit,
        );
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamRelease(string $releaseId): iterable
    {
        return $this->streamEnvelopes([
            'release_id' => $releaseId,
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamReleaseAggregate(string $releaseId, string $aggregateType, string $aggregateId): iterable
    {
        return $this->streamEnvelopes([
            'release_id' => $releaseId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamOperation(string $operationId): iterable
    {
        return $this->streamEnvelopes([
            'operation_id' => $operationId,
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @return iterable<StoredEventEnvelope>
     */
    public function streamCorrelation(string $correlationId): iterable
    {
        return $this->streamEnvelopes([
            'correlation_id' => $correlationId,
        ], [['column' => 'append_order', 'direction' => 'asc']]);
    }

    /**
     * @param  list<array{column:string,direction:'asc'|'desc'}>  $orderBy
     * @return iterable<AuditEntry>
     */
    public function searchAudit(AuditCriteria $criteria, array $orderBy): iterable
    {
        $filters = [
            'aggregate_type' => $this->normalized($criteria->aggregateType),
            'aggregate_id' => $this->normalized($criteria->aggregateId),
            'event_type' => $this->normalized($criteria->eventType),
            'release_id' => $this->normalized($criteria->releaseId),
            'operation_id' => $this->normalized($criteria->operationId),
            'correlation_id' => $this->normalized($criteria->correlationId),
            'recorded_from' => $criteria->recordedFrom,
            'recorded_until' => $criteria->recordedUntil,
            'text' => $this->normalized($criteria->text),
            'is_correction' => $criteria->isCorrection,
            'is_legacy' => $criteria->isLegacyImported,
            'actor' => $criteria->actor,
        ];

        foreach ($this->streamEnvelopes($filters, $orderBy) as $envelope) {
            yield $this->auditEntryFromEnvelope($envelope);
        }
    }

    public function countAudit(AuditCriteria $criteria): int
    {
        $count = 0;

        foreach ($this->searchAudit($criteria, [['column' => 'append_order', 'direction' => 'desc']]) as $_entry) {
            $count++;
        }

        return $count;
    }

    public function findAuditEntry(string $eventId): ?AuditEntry
    {
        return $this->findAuditEntries([$eventId])[$eventId] ?? null;
    }

    /**
     * @param  list<string>  $eventIds
     * @return array<string, AuditEntry>
     */
    public function findAuditEntries(array $eventIds): array
    {
        $normalizedIds = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $eventIds,
        ))));

        if ($normalizedIds === []) {
            return [];
        }

        $entriesById = [];

        foreach ($this->db->table('photon_events')->whereIn('event_id', $normalizedIds)->get() as $row) {
            $entry = $this->auditEntryFromEnvelope(StoredEventEnvelope::fromDatabaseRow($row));
            $entriesById[(string) $entry->getKey()] = $entry;
        }

        if (count($entriesById) === count($normalizedIds)) {
            return $entriesById;
        }

        $missing = array_fill_keys(array_diff($normalizedIds, array_keys($entriesById)), true);

        foreach ($this->partitions->archivedPartitionState() as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                $eventId = (string) ($archivedRow['event_id'] ?? '');

                if ($eventId === '' || ! isset($missing[$eventId])) {
                    continue;
                }

                $entry = $this->auditEntryFromEnvelope(StoredEventEnvelope::fromDatabaseRow((object) $archivedRow));
                $entriesById[$eventId] = $entry;
                unset($missing[$eventId]);

                if ($missing === []) {
                    return $entriesById;
                }
            }
        }

        return $entriesById;
    }

    /**
     * @return list<AuditEntry>
     */
    public function findChildrenByCausationId(string $eventId, ?string $correlationId = null): array
    {
        $children = [];

        $liveRows = $this->db->table('photon_events')
            ->where('metadata->causation_id', $eventId)
            ->when(
                $correlationId !== null,
                static fn ($query) => $query->where('correlation_id', $correlationId),
            )
            ->orderBy('append_order')
            ->orderBy('event_id')
            ->get();

        foreach ($liveRows as $row) {
            $children[] = $this->auditEntryFromEnvelope(StoredEventEnvelope::fromDatabaseRow($row));
        }

        $archivedStates = $correlationId === null
            ? $this->partitions->archivedPartitionState()
            : $this->partitions->matchingArchivedPartitions(['correlation_id' => $correlationId]);

        foreach ($archivedStates as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                $metadata = is_array($archivedRow['metadata'] ?? null) ? $archivedRow['metadata'] : [];

                if (($metadata['causation_id'] ?? null) !== $eventId) {
                    continue;
                }

                if ($correlationId !== null && ($archivedRow['correlation_id'] ?? null) !== $correlationId) {
                    continue;
                }

                $children[] = $this->auditEntryFromEnvelope(StoredEventEnvelope::fromDatabaseRow((object) $archivedRow));
            }
        }

        usort($children, static fn (AuditEntry $left, AuditEntry $right): int => [
            (int) $left->getAttribute('append_order'),
            (string) $left->getKey(),
        ] <=> [
            (int) $right->getAttribute('append_order'),
            (string) $right->getKey(),
        ]);

        return $children;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<array{column:string,direction:'asc'|'desc'}>  $orderBy
     * @return Generator<int, StoredEventEnvelope>
     */
    private function streamEnvelopes(array $filters, array $orderBy): Generator
    {
        $descending = ($orderBy[0]['direction'] ?? 'asc') === 'desc';

        $archivedStates = $this->partitions->matchingArchivedPartitions($filters);
        $archivedRows = [];

        foreach ($archivedStates as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                if (! $this->rowMatches($archivedRow, $filters)) {
                    continue;
                }

                $archivedRows[] = StoredEventEnvelope::fromDatabaseRow((object) $archivedRow);
            }
        }

        usort($archivedRows, fn (StoredEventEnvelope $a, StoredEventEnvelope $b): int => $descending
            ? $b->appendOrder <=> $a->appendOrder
            : $a->appendOrder <=> $b->appendOrder);

        if ($descending) {
            foreach ($this->liveRows($filters, $orderBy) as $row) {
                $envelope = StoredEventEnvelope::fromDatabaseRow($row);

                if (! $this->rowMatches($this->filterableRow($envelope), $filters)) {
                    continue;
                }

                yield $envelope;
            }

            foreach ($archivedRows as $row) {
                yield $row;
            }

            return;
        }

        foreach ($archivedRows as $row) {
            yield $row;
        }

        foreach ($this->liveRows($filters, $orderBy) as $row) {
            $envelope = StoredEventEnvelope::fromDatabaseRow($row);

            if (! $this->rowMatches($this->filterableRow($envelope), $filters)) {
                continue;
            }

            yield $envelope;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<array{column:string,direction:'asc'|'desc'}>  $orderBy
     * @return iterable<object>
     */
    private function liveRows(array $filters, array $orderBy): iterable
    {
        $query = $this->db->table('photon_events');

        foreach ([
            'aggregate_type',
            'aggregate_id',
            'event_type',
            'release_id',
            'operation_id',
            'correlation_id',
        ] as $column) {
            if (($filters[$column] ?? null) !== null) {
                $query->where($column, $filters[$column]);
            }
        }

        if (($filters['release_scope'] ?? null) === 'null') {
            $query->whereNull('release_id');
        }

        if (($filters['aggregate_ids_in'] ?? null) !== null) {
            $query->whereIn('aggregate_id', (array) $filters['aggregate_ids_in']);
        }

        if (($filters['aggregate_version_lte'] ?? null) !== null) {
            $query->where('aggregate_version', '<=', (int) $filters['aggregate_version_lte']);
        }

        if (($filters['aggregate_version_gte'] ?? null) !== null) {
            $query->where('aggregate_version', '>=', (int) $filters['aggregate_version_gte']);
        }

        if (($filters['append_order_gt'] ?? null) !== null) {
            $query->where('append_order', '>', (int) $filters['append_order_gt']);
        }

        if (($filters['recorded_from'] ?? null) instanceof DateTimeImmutable) {
            $query->where('recorded_at', '>=', $this->formatTimestamp($filters['recorded_from']));
        }

        if (($filters['recorded_until'] ?? null) instanceof DateTimeImmutable) {
            $query->where('recorded_at', '<=', $this->formatTimestamp($filters['recorded_until']));
        }

        if (($filters['effective_at_lte'] ?? null) instanceof DateTimeImmutable) {
            $query->where('effective_at', '<=', $this->formatTimestamp($filters['effective_at_lte']));
        }

        if (($filters['effective_at_gt'] ?? null) instanceof DateTimeImmutable) {
            $query->where('effective_at', '>', $this->formatTimestamp($filters['effective_at_gt']));
        }

        if (($filters['is_correction'] ?? null) !== null) {
            $query->where('metadata->is_correction', (bool) $filters['is_correction']);
        }

        foreach ($orderBy as $order) {
            $query->orderBy($order['column'], $order['direction']);
        }

        return $query->cursor();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private function rowMatches(array $row, array $filters): bool
    {
        foreach ([
            'aggregate_type' => 'aggregate_type',
            'aggregate_id' => 'aggregate_id',
            'event_type' => 'event_type',
            'release_id' => 'release_id',
            'operation_id' => 'operation_id',
            'correlation_id' => 'correlation_id',
        ] as $filterKey => $rowKey) {
            $expected = $filters[$filterKey] ?? null;

            if ($expected !== null && (($row[$rowKey] ?? null) !== $expected)) {
                return false;
            }
        }

        if (($filters['release_scope'] ?? null) === 'null' && ($row['release_id'] ?? null) !== null) {
            return false;
        }

        if (($filters['aggregate_ids_in'] ?? null) !== null) {
            $aggregateId = trim((string) ($row['aggregate_id'] ?? ''));

            if ($aggregateId === '' || ! in_array($aggregateId, (array) $filters['aggregate_ids_in'], true)) {
                return false;
            }
        }

        if (($filters['aggregate_version_lte'] ?? null) !== null && (int) ($row['aggregate_version'] ?? 0) > (int) $filters['aggregate_version_lte']) {
            return false;
        }

        if (($filters['aggregate_version_gte'] ?? null) !== null && (int) ($row['aggregate_version'] ?? 0) < (int) $filters['aggregate_version_gte']) {
            return false;
        }

        if (($filters['append_order_gt'] ?? null) !== null && (int) ($row['append_order'] ?? 0) <= (int) $filters['append_order_gt']) {
            return false;
        }

        if (($filters['recorded_from'] ?? null) instanceof DateTimeImmutable && ! $this->compareDate($row['recorded_at'] ?? null, '>=', $filters['recorded_from'])) {
            return false;
        }

        if (($filters['recorded_until'] ?? null) instanceof DateTimeImmutable && ! $this->compareDate($row['recorded_at'] ?? null, '<=', $filters['recorded_until'])) {
            return false;
        }

        if (($filters['effective_at_lte'] ?? null) instanceof DateTimeImmutable && ! $this->compareDate($row['effective_at'] ?? null, '<=', $filters['effective_at_lte'])) {
            return false;
        }

        if (($filters['effective_at_gt'] ?? null) instanceof DateTimeImmutable && ! $this->compareDate($row['effective_at'] ?? null, '>', $filters['effective_at_gt'])) {
            return false;
        }

        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];

        if (($filters['is_correction'] ?? null) !== null && (bool) ($metadata['is_correction'] ?? false) !== (bool) $filters['is_correction']) {
            return false;
        }

        if (
            ($filters['is_legacy'] ?? null) !== null
            && EventMetadata::legacyFlagFromValue($metadata['is_legacy'] ?? false) !== (bool) $filters['is_legacy']
        ) {
            return false;
        }

        if (($filters['corrects_event_ids_in'] ?? null) !== null) {
            $targetEventId = trim((string) ($metadata['corrects_event_id'] ?? ''));

            if ($targetEventId === '' || ! in_array($targetEventId, (array) $filters['corrects_event_ids_in'], true)) {
                return false;
            }
        }

        if (($filters['actor'] ?? null) instanceof AuditActorFilter) {
            $actor = $filters['actor'];
            $rawActor = $metadata['actor'] ?? null;
            $rawActorString = is_scalar($rawActor) ? trim((string) $rawActor) : '';

            if ($actor->isSystem()) {
                if (! in_array($rawActorString, ['', 'System', 'system'], true) && ! str_contains($rawActorString, '"type":"system"') && ! str_contains($rawActorString, '"label":"System"')) {
                    return false;
                }
            } elseif (! ($actor->isEmpty())) {
                $matched = false;

                foreach ($actor->tokens() as $token) {
                    if (stripos($rawActorString, $token) !== false) {
                        $matched = true;
                        break;
                    }
                }

                if (! $matched && $actor->normalizedType() !== null && $actor->normalizedId() !== null) {
                    $matched = str_contains($rawActorString, sprintf('"%s":"%s"', 'type', $actor->normalizedType()))
                        && str_contains($rawActorString, sprintf('"%s":"%s"', 'id', $actor->normalizedId()));
                    $matched = $matched || str_contains($rawActorString, sprintf('%s:%s|', $actor->normalizedType(), $actor->normalizedId()));
                }

                if (! $matched) {
                    return false;
                }
            }
        }

        if (($filters['text'] ?? null) !== null) {
            $needle = mb_strtolower((string) $filters['text']);
            $haystacks = [
                $row['aggregate_id'] ?? null,
                $row['event_type'] ?? null,
                $row['release_id'] ?? null,
                $row['operation_id'] ?? null,
                $row['correlation_id'] ?? null,
                $metadata['actor'] ?? null,
            ];
            $matched = false;

            foreach ($haystacks as $haystack) {
                if (is_scalar($haystack) && str_contains(mb_strtolower((string) $haystack), $needle)) {
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    private function auditEntryFromEnvelope(StoredEventEnvelope $envelope): AuditEntry
    {
        $entry = new AuditEntry;
        $entry->forceFill([
            'event_id' => $envelope->eventId,
            'append_order' => $envelope->appendOrder,
            'aggregate_type' => $envelope->aggregateType,
            'aggregate_id' => $envelope->aggregateId,
            'aggregate_version' => $envelope->aggregateVersion,
            'event_type' => $envelope->eventType,
            'schema_version' => $envelope->schemaVersion,
            'payload' => $envelope->payload,
            'metadata' => $envelope->metadata,
            'parent_event_id' => $envelope->parentEventId,
            'release_id' => $envelope->releaseId,
            'operation_id' => $envelope->operationId,
            'correlation_id' => $envelope->correlationId,
            'effective_at' => $envelope->effectiveAt,
            'recorded_at' => $envelope->recordedAt,
            'bumps_aggregate_version' => $envelope->bumpsAggregateVersion,
        ]);
        $entry->exists = true;

        return $entry;
    }

    private function isAfterSnapshotBoundary(StoredEventEnvelope $event, Snapshot $snapshot): bool
    {
        if ($snapshot->coveredUntilAppendOrder !== null) {
            return $event->appendOrder > $snapshot->coveredUntilAppendOrder;
        }

        if ($event->aggregateVersion > $snapshot->atAggregateVersion) {
            return true;
        }

        return ! $event->bumpsAggregateVersion
            && $event->aggregateVersion === $snapshot->atAggregateVersion
            && $event->recordedAt > ($snapshot->coveredUntilRecordedAt ?? $snapshot->createdAt);
    }

    private function compareDate(mixed $value, string $operator, DateTimeImmutable $expected): bool
    {
        $actual = $value instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))
            : new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));

        return match ($operator) {
            '>=' => $actual >= $expected,
            '<=' => $actual <= $expected,
            '>' => $actual > $expected,
            default => false,
        };
    }

    private function normalized(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function formatTimestamp(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }

    /**
     * @return array<string, mixed>
     */
    private function filterableRow(StoredEventEnvelope $envelope): array
    {
        return [
            'event_id' => $envelope->eventId,
            'append_order' => $envelope->appendOrder,
            'aggregate_type' => $envelope->aggregateType,
            'aggregate_id' => $envelope->aggregateId,
            'aggregate_version' => $envelope->aggregateVersion,
            'event_type' => $envelope->eventType,
            'schema_version' => $envelope->schemaVersion,
            'payload' => $envelope->payload,
            'metadata' => $envelope->metadata,
            'parent_event_id' => $envelope->parentEventId,
            'release_id' => $envelope->releaseId,
            'operation_id' => $envelope->operationId,
            'correlation_id' => $envelope->correlationId,
            'effective_at' => $envelope->effectiveAt,
            'recorded_at' => $envelope->recordedAt,
            'bumps_aggregate_version' => $envelope->bumpsAggregateVersion,
        ];
    }

    /**
     * @param  list<string>  $aggregateIds
     * @param  array<string, int>  $afterAggregateVersions
     * @return array<string, list<StoredEventEnvelope>>
     */
    private function ordinaryRowsUpToTime(
        string $aggregateType,
        array $aggregateIds,
        DateTimeImmutable $upToTime,
        array $afterAggregateVersions,
    ): array {
        $grouped = array_fill_keys($aggregateIds, []);
        $cutoff = $this->formatTimestamp($upToTime);

        foreach (
            $this->db->table('photon_events')
                ->where('aggregate_type', $aggregateType)
                ->whereIn('aggregate_id', $aggregateIds)
                ->whereNull('release_id')
                ->where('effective_at', '<=', $cutoff)
                ->where($this->aggregateVersionBoundaryClause($aggregateIds, $afterAggregateVersions))
                ->orderBy('append_order')
                ->cursor() as $row
        ) {
            $envelope = StoredEventEnvelope::fromDatabaseRow($row);
            $grouped[$envelope->aggregateId][] = $envelope;
        }

        $filters = [
            'aggregate_type' => $aggregateType,
            'aggregate_ids_in' => $aggregateIds,
            'release_scope' => 'null',
            'effective_at_lte' => $upToTime,
        ];

        foreach ($this->partitions->matchingArchivedPartitions($filters) as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                if (! $this->rowMatches($archivedRow, $filters)) {
                    continue;
                }

                $aggregateId = trim((string) ($archivedRow['aggregate_id'] ?? ''));
                $afterAggregateVersion = $afterAggregateVersions[$aggregateId] ?? null;

                if (
                    $afterAggregateVersion !== null
                    && (int) ($archivedRow['aggregate_version'] ?? 0) < $afterAggregateVersion
                ) {
                    continue;
                }

                $grouped[$aggregateId][] = StoredEventEnvelope::fromDatabaseRow((object) $archivedRow);
            }
        }

        foreach ($grouped as &$rows) {
            usort($rows, static fn (StoredEventEnvelope $left, StoredEventEnvelope $right): int => $left->appendOrder <=> $right->appendOrder);
        }
        unset($rows);

        return $grouped;
    }

    /**
     * @param  list<string>  $aggregateIds
     * @param  array<string, int>  $afterAggregateVersions
     * @param  array<string, list<StoredEventEnvelope>>  $ordinaryRows
     * @return array<string, list<StoredEventEnvelope>>
     */
    private function lateCorrectionRowsUpToTime(
        string $aggregateType,
        array $aggregateIds,
        DateTimeImmutable $upToTime,
        array $afterAggregateVersions,
        array $ordinaryRows,
    ): array {
        $grouped = array_fill_keys($aggregateIds, []);
        $cutoff = $this->formatTimestamp($upToTime);
        $correctionTargetJoinExpression = $this->correctionTargetJoinExpression();

        foreach (
            $this->db->table('photon_events as corrections')
                ->select('corrections.*')
                ->join('photon_events as targets', function ($join) use ($correctionTargetJoinExpression) {
                    $join->on('targets.aggregate_type', '=', 'corrections.aggregate_type')
                        ->on('targets.aggregate_id', '=', 'corrections.aggregate_id')
                        ->whereNull('targets.release_id')
                        ->whereRaw($correctionTargetJoinExpression);
                })
                ->where('corrections.aggregate_type', $aggregateType)
                ->whereIn('corrections.aggregate_id', $aggregateIds)
                ->whereNull('corrections.release_id')
                ->where('corrections.metadata->is_correction', true)
                ->where('targets.effective_at', '<=', $cutoff)
                ->where('corrections.effective_at', '>', $cutoff)
                ->where($this->aggregateVersionBoundaryClause($aggregateIds, $afterAggregateVersions, 'corrections'))
                ->orderBy('corrections.append_order')
                ->cursor() as $row
        ) {
            $envelope = StoredEventEnvelope::fromDatabaseRow($row);
            $grouped[$envelope->aggregateId][] = $envelope;
        }

        $eligibleTargetIds = [];

        foreach ($ordinaryRows as $aggregateId => $rows) {
            foreach ($rows as $row) {
                $eligibleTargetIds[$aggregateId][$row->eventId] = true;
            }
        }

        $filters = [
            'aggregate_type' => $aggregateType,
            'aggregate_ids_in' => $aggregateIds,
            'release_scope' => 'null',
            'effective_at_gt' => $upToTime,
            'is_correction' => true,
        ];

        foreach ($this->partitions->matchingArchivedPartitions($filters) as $state) {
            foreach ($this->partitions->archiveRows($state) as $archivedRow) {
                if (! $this->rowMatches($archivedRow, $filters)) {
                    continue;
                }

                $aggregateId = trim((string) ($archivedRow['aggregate_id'] ?? ''));
                $targetEventId = trim((string) (($archivedRow['metadata']['corrects_event_id'] ?? null) ?? ''));
                $afterAggregateVersion = $afterAggregateVersions[$aggregateId] ?? null;

                if (
                    $targetEventId === ''
                    || ! isset($eligibleTargetIds[$aggregateId][$targetEventId])
                    || (
                        $afterAggregateVersion !== null
                        && (int) ($archivedRow['aggregate_version'] ?? 0) < $afterAggregateVersion
                    )
                ) {
                    continue;
                }

                $grouped[$aggregateId][] = StoredEventEnvelope::fromDatabaseRow((object) $archivedRow);
            }
        }

        foreach ($grouped as &$rows) {
            usort($rows, static fn (StoredEventEnvelope $left, StoredEventEnvelope $right): int => $left->appendOrder <=> $right->appendOrder);
        }
        unset($rows);

        return $grouped;
    }

    private function correctionTargetJoinExpression(): string
    {
        $driverName = $this->db instanceof Connection
            ? $this->db->getDriverName()
            : '';

        return match ($driverName) {
            'pgsql' => "targets.event_id::text = corrections.metadata->>'corrects_event_id'",
            'sqlite' => 'targets.event_id = json_extract(corrections.metadata, \'$."corrects_event_id"\')',
            default => 'CAST(targets.event_id AS CHAR) = JSON_UNQUOTE(JSON_EXTRACT(corrections.metadata, \'$.corrects_event_id\'))',
        };
    }

    /**
     * @param  list<string>  $aggregateIds
     * @param  array<string, int>  $afterAggregateVersions
     */
    private function aggregateVersionBoundaryClause(
        array $aggregateIds,
        array $afterAggregateVersions,
        string $tableAlias = '',
    ): \Closure {
        return function ($query) use ($aggregateIds, $afterAggregateVersions, $tableAlias): void {
            $column = $tableAlias === '' ? 'aggregate_version' : $tableAlias.'.aggregate_version';
            $aggregateIdColumn = $tableAlias === '' ? 'aggregate_id' : $tableAlias.'.aggregate_id';

            foreach ($aggregateIds as $aggregateId) {
                $afterAggregateVersion = $afterAggregateVersions[$aggregateId] ?? null;

                $query->orWhere(function ($or) use ($aggregateId, $afterAggregateVersion, $aggregateIdColumn, $column): void {
                    $or->where($aggregateIdColumn, $aggregateId);

                    if ($afterAggregateVersion !== null) {
                        $or->where($column, '>=', $afterAggregateVersion);
                    }
                });
            }
        };
    }

    /**
     * @param  list<string>  $aggregateIds
     * @return list<string>
     */
    private function normalizeAggregateIds(array $aggregateIds): array
    {
        $normalized = [];

        foreach ($aggregateIds as $aggregateId) {
            $aggregateId = trim((string) $aggregateId);

            if ($aggregateId !== '') {
                $normalized[$aggregateId] = true;
            }
        }

        return array_keys($normalized);
    }

    /**
     * @return list<string>
     */
    private function liveAggregateIdsUpToTimePage(
        string $aggregateType,
        DateTimeImmutable $upToTime,
        int $limit,
        ?string $afterAggregateId,
    ): array {
        $query = $this->db->table('photon_events')
            ->select('aggregate_id')
            ->distinct()
            ->where('aggregate_type', $aggregateType)
            ->whereNull('release_id')
            ->where('effective_at', '<=', $this->formatTimestamp($upToTime));

        if ($afterAggregateId !== null) {
            $query->where('aggregate_id', '>', $afterAggregateId);
        }

        return $this->normalizeAggregateIds(
            $query
                ->orderBy('aggregate_id')
                ->limit($limit)
                ->pluck('aggregate_id')
                ->all(),
        );
    }

    /**
     * @return list<string>
     */
    private function archivedAggregateIdsUpToTimePage(
        string $aggregateType,
        DateTimeImmutable $upToTime,
        int $limit,
        ?string $afterAggregateId,
    ): array {
        $states = $this->partitions->matchingArchivedPartitionsForNullReleaseBulkDiscovery([
            'aggregate_type' => $aggregateType,
            'release_scope' => 'null',
        ]);

        if ($states === []) {
            return [];
        }

        $candidateSets = [];
        $cutoff = $this->formatTimestamp($upToTime);

        foreach ($states as $index => $state) {
            $candidateSet = $this->archivedAggregateCandidateSet(
                $state,
                $aggregateType,
                $cutoff,
                $afterAggregateId,
                $limit,
            );

            if ($candidateSet === null) {
                continue;
            }

            $candidateSets[$index] = $candidateSet;
        }

        $results = [];
        $seen = [];

        while (count($results) < $limit) {
            if ($candidateSets === []) {
                break;
            }

            $nextAggregateId = null;

            foreach ($candidateSets as $candidateSet) {
                $candidateId = $candidateSet['aggregate_ids'][$candidateSet['position']] ?? null;

                if (! is_string($candidateId) || $candidateId === '') {
                    continue;
                }

                if ($nextAggregateId === null || $candidateId < $nextAggregateId) {
                    $nextAggregateId = $candidateId;
                }
            }

            if ($nextAggregateId === null) {
                break;
            }

            foreach ($candidateSets as $index => $candidateSet) {
                if (($candidateSet['aggregate_ids'][$candidateSet['position']] ?? null) !== $nextAggregateId) {
                    continue;
                }

                $candidateSets[$index]['position']++;

                if (($candidateSets[$index]['aggregate_ids'][$candidateSets[$index]['position']] ?? null) === null) {
                    unset($candidateSets[$index]);
                }
            }

            if (isset($seen[$nextAggregateId])) {
                continue;
            }

            $seen[$nextAggregateId] = true;
            $results[] = $nextAggregateId;
        }

        return $results;
    }

    /**
     * @param  list<string>  $liveAggregateIds
     * @param  list<string>  $archivedAggregateIds
     * @return list<string>
     */
    private function mergeAggregateIdPages(array $liveAggregateIds, array $archivedAggregateIds, int $limit): array
    {
        $merged = [];
        $liveIndex = 0;
        $archivedIndex = 0;

        while (count($merged) < $limit) {
            $liveAggregateId = $liveAggregateIds[$liveIndex] ?? null;
            $archivedAggregateId = $archivedAggregateIds[$archivedIndex] ?? null;

            if (! is_string($liveAggregateId) && ! is_string($archivedAggregateId)) {
                break;
            }

            if (
                is_string($liveAggregateId)
                && (! is_string($archivedAggregateId) || $liveAggregateId < $archivedAggregateId)
            ) {
                $merged[] = $liveAggregateId;
                $liveIndex++;

                continue;
            }

            if (
                is_string($archivedAggregateId)
                && (! is_string($liveAggregateId) || $archivedAggregateId < $liveAggregateId)
            ) {
                $merged[] = $archivedAggregateId;
                $archivedIndex++;

                continue;
            }

            if (is_string($liveAggregateId)) {
                $merged[] = $liveAggregateId;
                $liveIndex++;
                $archivedIndex++;
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{
     *     aggregate_ids: list<string>,
     *     position: int
     * }|null
     */
    private function archivedAggregateCandidateSet(
        array $state,
        string $aggregateType,
        string $cutoff,
        ?string $afterAggregateId,
        int $limit,
    ): ?array {
        $aggregateIds = $this->archivedQualifyingAggregateIds(
            $state,
            $aggregateType,
            $cutoff,
            $afterAggregateId,
            $limit,
        );

        if ($aggregateIds === []) {
            return null;
        }

        return [
            'aggregate_ids' => $aggregateIds,
            'position' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function archivedQualifyingAggregateIds(
        array $state,
        string $aggregateType,
        string $cutoff,
        ?string $afterAggregateId,
        int $limit,
    ): array {
        $searchIndex = is_array($state['search_index'] ?? null) ? $state['search_index'] : [];
        $typedAggregateIds = $this->normalizeAggregateIds(
            (array) (($searchIndex['null_release_aggregate_ids_by_type'][$aggregateType] ?? null) ?? []),
        );
        $minEffectiveAtById = $this->archivedAggregateMinEffectiveAtById($searchIndex, $aggregateType);
        $partitionMinimum = trim((string) (($searchIndex['null_release_partition_min_effective_at_by_type'][$aggregateType] ?? null) ?? ''));

        if ($typedAggregateIds === [] || $minEffectiveAtById === []) {
            return [];
        }

        if ($partitionMinimum !== '' && $partitionMinimum > $cutoff) {
            return [];
        }

        $position = $afterAggregateId === null
            ? 0
            : $this->aggregateIdLowerBound($typedAggregateIds, $afterAggregateId);
        $qualifyingIds = [];

        for ($index = $position, $count = count($typedAggregateIds); $index < $count && count($qualifyingIds) < $limit; $index++) {
            $aggregateId = $typedAggregateIds[$index];

            if (($minEffectiveAtById[$aggregateId] ?? null) === null || $minEffectiveAtById[$aggregateId] > $cutoff) {
                continue;
            }

            $qualifyingIds[] = $aggregateId;
        }

        return $qualifyingIds;
    }

    /**
     * @param  array<string, mixed>  $searchIndex
     * @return array<string, string>
     */
    private function archivedAggregateMinEffectiveAtById(array $searchIndex, string $aggregateType): array
    {
        $typedMinimums = $searchIndex['null_release_aggregate_min_effective_at_by_type'][$aggregateType] ?? null;

        if (! is_array($typedMinimums)) {
            return [];
        }

        $minimums = [];

        foreach ($typedMinimums as $aggregateId => $effectiveAt) {
            $aggregateId = trim((string) $aggregateId);
            $effectiveAt = trim((string) $effectiveAt);

            if ($aggregateId === '' || $effectiveAt === '') {
                continue;
            }

            $minimums[$aggregateId] = $effectiveAt;
        }

        ksort($minimums);

        return $minimums;
    }

    /**
     * @param  list<string>  $aggregateIds
     */
    private function aggregateIdLowerBound(array $aggregateIds, string $afterAggregateId): int
    {
        $low = 0;
        $high = count($aggregateIds);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($aggregateIds[$middle] <= $afterAggregateId) {
                $low = $middle + 1;

                continue;
            }

            $high = $middle;
        }

        return $low;
    }

    /**
     * @param  list<StoredEventEnvelope>  $ordinaryRows
     * @param  list<StoredEventEnvelope>  $lateCorrections
     * @return Generator<int, StoredEventEnvelope>
     */
    private function mergeOrderedRows(array $ordinaryRows, array $lateCorrections): Generator
    {
        $ordinaryIndex = 0;
        $correctionIndex = 0;
        $ordinaryCount = count($ordinaryRows);
        $correctionCount = count($lateCorrections);

        while ($ordinaryIndex < $ordinaryCount || $correctionIndex < $correctionCount) {
            $ordinary = $ordinaryRows[$ordinaryIndex] ?? null;
            $correction = $lateCorrections[$correctionIndex] ?? null;

            if ($ordinary !== null && ($correction === null || $ordinary->appendOrder <= $correction->appendOrder)) {
                $ordinaryIndex++;
                yield $ordinary;

                continue;
            }

            if ($correction !== null) {
                $correctionIndex++;
                yield $correction;
            }
        }
    }
}
