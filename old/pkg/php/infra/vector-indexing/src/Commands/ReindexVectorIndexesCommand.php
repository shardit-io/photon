<?php

namespace Init\VectorIndexing\Commands;

use Illuminate\Console\Command;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Actions\ResetVectorIndexTrackingAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;
use Init\VectorIndexing\Registry\VectorIndexRegistry;

class ReindexVectorIndexesCommand extends Command
{
    public const NAME = 'vector-indexing:reindex';

    protected $signature = self::NAME . '
        {indexes?* : Registered index keys to queue for reindex. If omitted, all indexes are queued}
        {--chunk=1000 : Chunk size while traversing source models}
        {--reset-state : Clear sync state and pending reservations for the selected indexes before queueing}';

    protected $description = 'Queue a full reindex for one or more registered vector indexes.';

    public function handle(
        VectorIndexRegistry $indexes,
        EnqueueVectorIndexSyncAction $enqueueSync,
        ResetVectorIndexTrackingAction $resetTracking,
    ): int {
        $selectedIndexes = $this->selectedIndexes($indexes);
        $chunkSize = max(1, (int) $this->option('chunk'));

        if ($this->option('reset-state')) {
            $reset = $resetTracking->execute($selectedIndexes);
            $this->line(sprintf('reset_states=%d reset_syncs=%d', $reset['states'], $reset['syncs']));
        }

        $queued = 0;

        foreach ($selectedIndexes as $indexKey) {
            $index = $indexes->get($indexKey);

            $index->chunkDocumentIds($chunkSize, function (array $ids) use ($enqueueSync, $index, &$queued): void {
                $queued += $enqueueSync->enqueueMany(
                    $index->key(),
                    $ids,
                    VectorIndexSyncOperation::UPSERT,
                );
            });
        }

        $this->info(sprintf('queued=%d', $queued));

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function selectedIndexes(VectorIndexRegistry $indexes): array
    {
        $selected = array_values(array_unique(array_filter(
            $this->argument('indexes') ?? [],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        return $selected === [] ? $indexes->keys() : $selected;
    }
}
