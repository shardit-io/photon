<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

final readonly class ColdStorageArchiveResult
{
    /**
     * @param  array{
     *     aggregate_types: list<string>,
     *     aggregate_ids: list<string>,
     *     event_types: list<string>,
     *     release_ids: list<string>,
     *     operation_ids: list<string>,
     *     correlation_ids: list<string>,
     *     release_scopes: list<string>,
     *     null_release_aggregate_ids_by_type: array<string, list<string>>,
     *     null_release_aggregate_min_effective_at_by_type: array<string, array<string, string>>,
     *     null_release_partition_min_effective_at_by_type: array<string, string>
     * }  $searchIndex
     */
    public function __construct(
        public string $partitionKey,
        public string $archivePath,
        public string $checksum,
        public int $rowCount,
        public ?int $minAppendOrder,
        public ?int $maxAppendOrder,
        public array $searchIndex,
    ) {}
}
