<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Facades\Bus;
use Init\VectorIndexing\Jobs\ProcessVectorIndexSyncChunkJob;
use Init\VectorIndexing\Support\VectorIndexingConfig;

class DispatchVectorIndexSyncBatchAction
{
    public function __construct(
        private readonly ClaimVectorIndexSyncRowsAction $claimRows,
        private readonly VectorIndexingConfig $config,
    ) {}

    /**
     * @return array{count:int, batch_id:string|null}
     */
    public function execute(?int $claimChunk = null, ?int $jobChunk = null): array
    {
        $claim = $this->claimRows->execute($claimChunk ?? $this->config->claimChunk());

        if ($claim['sync_ids'] === [] || $claim['reservation_token'] === null) {
            return [
                'count' => 0,
                'batch_id' => null,
            ];
        }

        $jobs = [];

        foreach (array_chunk($claim['sync_ids'], $jobChunk ?? $this->config->jobChunk()) as $chunk) {
            $jobs[] = new ProcessVectorIndexSyncChunkJob(
                reservationToken: $claim['reservation_token'],
                syncIds: $chunk,
            );
        }

        $batch = Bus::batch($jobs)
            ->name($this->config->batchNamePrefix() . ':' . $claim['reservation_token']);

        if ($this->config->queueConnection() !== null) {
            $batch = $batch->onConnection($this->config->queueConnection());
        }

        if ($this->config->queue() !== null) {
            $batch = $batch->onQueue($this->config->queue());
        }

        $dispatched = $batch->dispatch();

        return [
            'count' => count($claim['sync_ids']),
            'batch_id' => $dispatched->id,
        ];
    }
}
