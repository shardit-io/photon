<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

final class ArchivedSearchIndex
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function fromRows(array $rows): array
    {
        $aggregateTypes = [];
        $aggregateIds = [];
        $eventTypes = [];
        $releaseIds = [];
        $operationIds = [];
        $correlationIds = [];
        $releaseScopes = [];
        $nullReleaseAggregateIdsByType = [];
        $nullReleaseAggregateMinEffectiveAtByType = [];
        $nullReleasePartitionMinEffectiveAtByType = [];

        foreach ($rows as $row) {
            $aggregateType = trim((string) ($row['aggregate_type'] ?? ''));
            $aggregateId = trim((string) ($row['aggregate_id'] ?? ''));
            $eventType = trim((string) ($row['event_type'] ?? ''));
            $effectiveAt = trim((string) ($row['effective_at'] ?? ''));
            $releaseId = self::nullableTrimmedString($row['release_id'] ?? null);
            $operationId = self::nullableTrimmedString($row['operation_id'] ?? null);
            $correlationId = self::nullableTrimmedString($row['correlation_id'] ?? null);

            if ($aggregateType !== '') {
                $aggregateTypes[$aggregateType] = true;
            }

            if ($aggregateId !== '') {
                $aggregateIds[$aggregateId] = true;
            }

            if ($eventType !== '') {
                $eventTypes[$eventType] = true;
            }

            if ($releaseId !== null) {
                $releaseIds[$releaseId] = true;
            }

            if ($operationId !== null) {
                $operationIds[$operationId] = true;
            }

            if ($correlationId !== null) {
                $correlationIds[$correlationId] = true;
            }

            $releaseScope = $releaseId === null ? 'null' : 'release';
            $releaseScopes[$releaseScope] = true;

            if ($releaseScope !== 'null' || $aggregateType === '' || $aggregateId === '' || $effectiveAt === '') {
                continue;
            }

            $nullReleaseAggregateIdsByType[$aggregateType][$aggregateId] = true;
            $currentMinimum = $nullReleaseAggregateMinEffectiveAtByType[$aggregateType][$aggregateId] ?? null;

            if (! is_string($currentMinimum) || $effectiveAt < $currentMinimum) {
                $nullReleaseAggregateMinEffectiveAtByType[$aggregateType][$aggregateId] = $effectiveAt;
            }

            $partitionMinimum = $nullReleasePartitionMinEffectiveAtByType[$aggregateType] ?? null;

            if (! is_string($partitionMinimum) || $effectiveAt < $partitionMinimum) {
                $nullReleasePartitionMinEffectiveAtByType[$aggregateType] = $effectiveAt;
            }
        }

        foreach ($nullReleaseAggregateIdsByType as $aggregateType => $aggregateIdsForType) {
            $sortedAggregateIds = array_keys($aggregateIdsForType);
            sort($sortedAggregateIds);
            $nullReleaseAggregateIdsByType[$aggregateType] = $sortedAggregateIds;
            ksort($nullReleaseAggregateMinEffectiveAtByType[$aggregateType]);
        }

        ksort($nullReleasePartitionMinEffectiveAtByType);

        return [
            'aggregate_types' => self::sortedKeys($aggregateTypes),
            'aggregate_ids' => self::sortedKeys($aggregateIds),
            'event_types' => self::sortedKeys($eventTypes),
            'release_ids' => self::sortedKeys($releaseIds),
            'operation_ids' => self::sortedKeys($operationIds),
            'correlation_ids' => self::sortedKeys($correlationIds),
            'release_scopes' => self::sortedKeys($releaseScopes),
            'null_release_aggregate_ids_by_type' => $nullReleaseAggregateIdsByType,
            'null_release_aggregate_min_effective_at_by_type' => $nullReleaseAggregateMinEffectiveAtByType,
            'null_release_partition_min_effective_at_by_type' => $nullReleasePartitionMinEffectiveAtByType,
        ];
    }

    private static function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_scalar($value) && $value !== null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @param  array<string, bool>  $values
     * @return list<string>
     */
    private static function sortedKeys(array $values): array
    {
        $sorted = array_keys($values);
        sort($sorted);

        return $sorted;
    }
}
