<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use Illuminate\Database\ConnectionInterface;
use Init\Photon\VersionedState\Archive\ArchiveStorage;

final class ColdStorageMover
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly ArchiveStorage $storage,
    ) {}

    public function archive(PartitionMonth $partition): ColdStorageArchiveResult
    {
        $rows = $this->db->table('photon_events')
            ->where('recorded_at', '>=', $partition->startsAt->format('Y-m-d H:i:s.u'))
            ->where('recorded_at', '<', $partition->endsAtExclusive->format('Y-m-d H:i:s.u'))
            ->orderBy('append_order')
            ->get()
            ->map(fn (object $row): array => [
                'event_id' => (string) $row->event_id,
                'append_order' => (int) $row->append_order,
                'aggregate_type' => (string) $row->aggregate_type,
                'aggregate_id' => (string) $row->aggregate_id,
                'aggregate_version' => (int) $row->aggregate_version,
                'event_type' => (string) $row->event_type,
                'schema_version' => (int) $row->schema_version,
                'payload' => is_string($row->payload) ? json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR) : (array) $row->payload,
                'metadata' => is_string($row->metadata) ? json_decode($row->metadata, true, flags: JSON_THROW_ON_ERROR) : (array) $row->metadata,
                'parent_event_id' => $row->parent_event_id,
                'release_id' => $row->release_id,
                'operation_id' => $row->operation_id,
                'correlation_id' => $row->correlation_id,
                'effective_at' => (string) $row->effective_at,
                'recorded_at' => (string) $row->recorded_at,
                'bumps_aggregate_version' => (bool) $row->bumps_aggregate_version,
            ])
            ->all();

        $checksum = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $searchIndex = ArchivedSearchIndex::fromRows($rows);

        $archivePath = $this->storage->writePartitionArchive($partition->key, [
            'manifest' => [
                'partition' => $partition->key,
                'row_count' => count($rows),
                'checksum' => $checksum,
                'min_append_order' => $rows === [] ? null : (int) $rows[0]['append_order'],
                'max_append_order' => $rows === [] ? null : (int) $rows[array_key_last($rows)]['append_order'],
                'search_index' => $searchIndex,
            ],
            'rows' => $rows,
        ]);

        $archive = $this->storage->readPartitionArchive($archivePath);
        $storedRows = is_array($archive['rows'] ?? null) ? $archive['rows'] : [];
        $storedManifest = is_array($archive['manifest'] ?? null) ? $archive['manifest'] : [];
        $storedChecksum = hash('sha256', json_encode($storedRows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (
            $storedChecksum !== $checksum
            || (int) ($storedManifest['row_count'] ?? -1) !== count($rows)
            || (int) ($storedManifest['min_append_order'] ?? -1) !== (int) ($rows[0]['append_order'] ?? -1)
            || (int) ($storedManifest['max_append_order'] ?? -1) !== (int) ($rows[array_key_last($rows)]['append_order'] ?? -1)
        ) {
            throw new \RuntimeException(sprintf('Partition archive verification failed for [%s].', $partition->key));
        }

        return new ColdStorageArchiveResult(
            partitionKey: $partition->key,
            archivePath: $archivePath,
            checksum: $checksum,
            rowCount: count($rows),
            minAppendOrder: $rows === [] ? null : (int) $rows[0]['append_order'],
            maxAppendOrder: $rows === [] ? null : (int) $rows[array_key_last($rows)]['append_order'],
            searchIndex: $searchIndex,
        );
    }

    public function purge(string $archivePath): void
    {
        if ($this->storage->exists($archivePath)) {
            $this->storage->deletePartitionArchive($archivePath);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function read(string $archivePath): array
    {
        return $this->storage->readPartitionArchive($archivePath);
    }

    /**
     * @return array<string, mixed>
     */
    public function readManifest(string $archivePath): array
    {
        return $this->storage->readPartitionArchiveManifest($archivePath);
    }
}
