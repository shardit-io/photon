<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Commands;

use Illuminate\Console\Command;
use Init\Spatie\MediaLibrary\TemporaryUploads\Actions\PruneExpiredTemporaryUploadsAction;

class PruneTemporaryUploadsCommand extends Command
{
    protected $signature = 'temporary-uploads:prune';

    protected $description = 'Delete expired temporary uploads and their media.';

    public function handle(PruneExpiredTemporaryUploadsAction $action): int
    {
        $deleted = $action->execute();

        $this->info(sprintf('Pruned %d expired temporary uploads.', $deleted));

        return self::SUCCESS;
    }
}
