<?php

namespace Init\Publication\Commands;

use Illuminate\Console\Command;
use Init\Publication\Actions\SyncPublicationTaxonomiesAction;

class SyncPublicationTaxonomiesCommand extends Command
{
    protected $signature = 'publication:sync-taxonomies';

    protected $description = 'Synchronize publication taxonomies';

    public function handle(SyncPublicationTaxonomiesAction $action): int
    {
        $action->handle();

        $this->info('Publication taxonomies synchronized.');

        return self::SUCCESS;
    }
}
