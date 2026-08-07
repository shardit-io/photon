<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Read-only accessor for the photon_references projection.
 *
 * Returns Reference value objects; absent rows surface as null (the
 * resolver decides how to treat dangling references).
 */
final class ReferenceRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @template TTarget
     *
     * @return Reference<TTarget>|null
     */
    public function find(string $referenceId): ?Reference
    {
        $row = $this->connection()->table(ReferenceProjector::TABLE)
            ->where('reference_id', $referenceId)
            ->first();

        if ($row === null) {
            return null;
        }

        return $this->mapRow($row);
    }

    /**
     * @param  list<string>  $referenceIds
     * @return array<string, Reference>
     */
    public function findMany(array $referenceIds): array
    {
        $normalized = array_values(array_filter(
            array_unique(array_map(static fn (string $referenceId): string => trim($referenceId), $referenceIds)),
            static fn (string $referenceId): bool => $referenceId !== '',
        ));

        if ($normalized === []) {
            return [];
        }

        $rows = $this->connection()->table(ReferenceProjector::TABLE)
            ->whereIn('reference_id', $normalized)
            ->get();

        $references = [];

        foreach ($rows as $row) {
            $reference = $this->mapRow($row);
            $references[$reference->referenceId] = $reference;
        }

        return $references;
    }

    private function mapRow(object $row): Reference
    {
        $rawMetadata = $row->metadata ?? '[]';
        $decoded = is_string($rawMetadata)
            ? json_decode($rawMetadata, true, flags: JSON_THROW_ON_ERROR)
            : (is_array($rawMetadata) ? $rawMetadata : []);
        $metadata = is_array($decoded) ? $decoded : [];

        $binding = Binding::fromArray([
            'kind' => $row->binding_kind,
            'pinned_aggregate_version' => $row->pinned_aggregate_version,
            'pinned_time' => $row->pinned_time,
            'metadata' => $metadata,
        ]);

        return new Reference(
            referenceId: (string) $row->reference_id,
            sourceAggregateType: (string) $row->source_aggregate_type,
            sourceAggregateId: (string) $row->source_aggregate_id,
            targetAggregateType: $row->target_aggregate_type !== null ? (string) $row->target_aggregate_type : null,
            targetAggregateId: $row->target_aggregate_id !== null ? (string) $row->target_aggregate_id : null,
            binding: $binding,
        );
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
