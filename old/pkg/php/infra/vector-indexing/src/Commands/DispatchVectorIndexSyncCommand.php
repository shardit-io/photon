<?php

namespace Init\VectorIndexing\Commands;

use Illuminate\Console\Command;
use Init\VectorIndexing\Actions\DispatchVectorIndexSyncBatchAction;
use Init\VectorIndexing\Actions\ReleaseStaleVectorIndexSyncReservationsAction;
use Init\VectorIndexing\Actions\ScanVectorIndexesAction;
use Init\VectorIndexing\Support\VectorIndexingConfig;

class DispatchVectorIndexSyncCommand extends Command
{
    public const NAME = 'vector-indexing:dispatch';

    protected $signature = self::NAME . '
        {--skip-scan : Do not scan source tables before dispatching}
        {--scan-chunk= : Override scan chunk size for this run}
        {--claim-chunk= : Override claim chunk size for this run}
        {--job-chunk= : Override job chunk size for this run}';

    protected $description = 'Scan registered vector indexes, enqueue sync items, and dispatch a batch of sync jobs.';

    public function handle(
        ScanVectorIndexesAction $scanIndexes,
        ReleaseStaleVectorIndexSyncReservationsAction $releaseStale,
        DispatchVectorIndexSyncBatchAction $dispatchBatch,
        VectorIndexingConfig $config,
    ): int {
        $released = $releaseStale->execute();

        $scanChunk = $this->option('scan-chunk');
        $claimChunk = $this->option('claim-chunk');
        $jobChunk = $this->option('job-chunk');

        $queued = $this->option('skip-scan')
            ? 0
            : $scanIndexes->execute(
                limit: $scanChunk === null ? $config->scanChunk() : max(1, (int) $scanChunk),
            );

        $dispatch = $dispatchBatch->execute(
            claimChunk: $claimChunk === null ? $config->claimChunk() : max(1, (int) $claimChunk),
            jobChunk: $jobChunk === null ? $config->jobChunk() : max(1, (int) $jobChunk),
        );

        $this->info(sprintf(
            'released=%d queued=%d dispatched=%d batch=%s',
            $released,
            $queued,
            $dispatch['count'],
            $dispatch['batch_id'] ?? '-',
        ));

        return self::SUCCESS;
    }
}
