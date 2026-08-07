<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\VersionedState\Async\OutboxWorker;

final class AsyncOutboxWorkerCommand extends Command
{
    protected $signature = 'photon:async-outbox:drain
        {--limit=100 : Maximum outbox rows to process in this run.}';

    protected $description = 'Drain Photon async projection outbox rows once.';

    public function handle(OutboxWorker $worker): int
    {
        $processed = $worker->runOnce(max(1, (int) $this->option('limit')));

        $this->components->info(sprintf('Processed [%d] async outbox row(s).', $processed));

        return self::SUCCESS;
    }
}
