<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Qdrant\Client\Qdrant;
use Init\Qdrant\Dtos\Points\Upsert\QdrantUpsertPoint;
use Init\VectorIndexing\Contracts\VectorIndex;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;
use Init\VectorIndexing\Models\VectorIndexSync;
use Init\VectorIndexing\Registry\VectorIndexRegistry;
use Init\VectorIndexing\Support\VectorIndexingConfig;
use Init\VectorIndexing\ValueObjects\VectorDocument;
use RuntimeException;

class SyncVectorIndexChunkAction
{
    public function __construct(
        private readonly Qdrant $qdrant,
        private readonly VectorIndexingConfig $config,
        private readonly GenerateEmbeddingsAction $generateEmbeddings,
        private readonly VectorIndexRegistry $indexes,
    ) {}

    /**
     * @param array<int, string> $syncIds
     */
    public function execute(string $reservationToken, array $syncIds): int
    {
        $rows = VectorIndexSync::query()
            ->where('reservation_token', $reservationToken)
            ->whereIn('id', $syncIds)
            ->orderBy('created_at')
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }

        $processed = 0;

        foreach ($rows->groupBy('index_key') as $indexKey => $indexRows) {
            $this->processRows(
                $this->indexes->get((string) $indexKey),
                $indexRows->values(),
            );

            $processed += $indexRows->count();
        }

        return $processed;
    }

    /**
     * @param Collection<int, VectorIndexSync> $rows
     */
    private function processRows(VectorIndex $index, Collection $rows): void
    {
        $deleteIds = $rows
            ->where('operation', VectorIndexSyncOperation::DELETE->value)
            ->pluck('subject_id')
            ->all();

        $upsertIds = $rows
            ->where('operation', VectorIndexSyncOperation::UPSERT->value)
            ->pluck('subject_id')
            ->all();

        $documents = $index->loadDocuments($upsertIds);
        $missingIds = array_values(array_diff($upsertIds, $documents->pluck('id')->all()));
        $deleteIds = array_values(array_unique(array_merge($deleteIds, $missingIds)));

        foreach ($documents->chunk($this->config->embeddingChunk()) as $chunk) {
            $texts = $chunk
                ->map(fn (VectorDocument $document): string => $document->text)
                ->values()
                ->all();

            $embeddings = $this->generateEmbeddings->execute($texts);

            if (count($embeddings) !== $chunk->count()) {
                throw new RuntimeException(sprintf('Vector index [%s] embeddings count mismatch.', $index->key()));
            }

            $points = [];
            foreach ($chunk->values() as $position => $document) {
                $points[] = QdrantUpsertPoint::new(
                    $document->id,
                    [$this->config->vectorName() => $embeddings[$position]],
                    $document->payload,
                );
            }

            $this->qdrant->upsertPoints($index->collection(), $points);
        }

        foreach (array_chunk($deleteIds, $this->config->embeddingChunk()) as $chunk) {
            if ($chunk === []) {
                continue;
            }

            $this->qdrant->deletePoints($index->collection(), $chunk);
        }

        DB::transaction(function () use ($index, $documents, $deleteIds, $rows): void {
            $this->upsertStateRows($index->key(), $documents);
            $this->deleteStateRows($index->key(), $deleteIds);
            $this->deleteSyncRows($rows);
        });
    }

    /**
     * @param Collection<int, VectorDocument> $documents
     */
    private function upsertStateRows(string $indexKey, Collection $documents): void
    {
        if ($documents->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];

        foreach ($documents as $document) {
            $rows[] = [
                'id' => Str::uuid()->toString(),
                'index_key' => $indexKey,
                'subject_id' => $document->id,
                'source_updated_at' => $document->sourceUpdatedAt,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('vector_index_states')->upsert(
            $rows,
            ['index_key', 'subject_id'],
            ['source_updated_at', 'synced_at', 'updated_at'],
        );
    }

    /**
     * @param array<int, string> $subjectIds
     */
    private function deleteStateRows(string $indexKey, array $subjectIds): void
    {
        $subjectIds = array_values(array_unique(array_filter(
            $subjectIds,
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        if ($subjectIds === []) {
            return;
        }

        DB::table('vector_index_states')
            ->where('index_key', $indexKey)
            ->whereIn('subject_id', $subjectIds)
            ->delete();
    }

    /**
     * @param Collection<int, VectorIndexSync> $rows
     */
    private function deleteSyncRows(Collection $rows): void
    {
        VectorIndexSync::query()
            ->whereIn('id', $rows->pluck('id')->all())
            ->delete();
    }
}
