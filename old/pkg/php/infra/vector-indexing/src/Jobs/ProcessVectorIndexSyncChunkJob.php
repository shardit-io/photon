<?php

namespace Init\VectorIndexing\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Init\VectorIndexing\Actions\SyncVectorIndexChunkAction;
use Init\VectorIndexing\Models\VectorIndexSync;
use Throwable;

class ProcessVectorIndexSyncChunkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @param array<int, string> $syncIds
     */
    public function __construct(
        public readonly string $reservationToken,
        public readonly array $syncIds,
    ) {
        $this->afterCommit();
    }

    public function handle(SyncVectorIndexChunkAction $syncChunk): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $syncChunk->execute($this->reservationToken, $this->syncIds);
    }

    public function failed(?Throwable $exception): void
    {
        VectorIndexSync::query()
            ->where('reservation_token', $this->reservationToken)
            ->whereIn('id', $this->syncIds)
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => $exception?->getMessage(),
                'updated_at' => now(),
            ]);
    }
}
