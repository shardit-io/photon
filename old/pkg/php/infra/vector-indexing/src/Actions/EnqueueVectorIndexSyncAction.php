<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;
use Init\VectorIndexing\Enums\VectorIndexSyncStatus;

class EnqueueVectorIndexSyncAction
{
    public function enqueue(string $indexKey, string $subjectId, VectorIndexSyncOperation $operation): int
    {
        return $this->enqueueMany($indexKey, [$subjectId], $operation);
    }

    /**
     * @param array<int, string> $subjectIds
     */
    public function enqueueMany(string $indexKey, array $subjectIds, VectorIndexSyncOperation $operation): int
    {
        $subjectIds = array_values(array_unique(array_filter(
            $subjectIds,
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        if ($indexKey === '' || $subjectIds === []) {
            return 0;
        }

        $inserted = 0;

        foreach (array_chunk($subjectIds, 500) as $chunk) {
            $now = now();
            $rows = [];

            foreach ($chunk as $subjectId) {
                $rows[] = [
                    'id' => Str::uuid()->toString(),
                    'index_key' => $indexKey,
                    'subject_id' => $subjectId,
                    'operation' => $operation->value,
                    'status' => VectorIndexSyncStatus::PENDING->value,
                    'reservation_token' => null,
                    'attempts' => 0,
                    'reserved_at' => null,
                    'last_error' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $inserted += DB::table('vector_index_syncs')->insertOrIgnore($rows);
        }

        return $inserted;
    }
}
