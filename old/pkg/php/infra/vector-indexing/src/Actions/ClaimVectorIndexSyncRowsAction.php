<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\VectorIndexing\Enums\VectorIndexSyncStatus;
use Init\VectorIndexing\Models\VectorIndexSync;

class ClaimVectorIndexSyncRowsAction
{
    /**
     * @return array{reservation_token:string|null, sync_ids:array<int, string>}
     */
    public function execute(int $limit): array
    {
        return DB::transaction(function () use ($limit): array {
            $rows = VectorIndexSync::query()
                ->where('status', VectorIndexSyncStatus::PENDING->value)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lock('FOR UPDATE SKIP LOCKED')
                ->limit($limit)
                ->get(['id']);

            if ($rows->isEmpty()) {
                return [
                    'reservation_token' => null,
                    'sync_ids' => [],
                ];
            }

            $reservationToken = Str::uuid()->toString();
            $syncIds = $rows->pluck('id')->all();

            VectorIndexSync::query()
                ->whereIn('id', $syncIds)
                ->update([
                    'status' => VectorIndexSyncStatus::RESERVED->value,
                    'reservation_token' => $reservationToken,
                    'reserved_at' => now(),
                    'updated_at' => now(),
                ]);

            return [
                'reservation_token' => $reservationToken,
                'sync_ids' => $syncIds,
            ];
        }, 3);
    }
}
