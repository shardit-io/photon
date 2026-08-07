<?php

namespace Init\Taxonomy\Commands;

use Illuminate\Console\Command;
use Init\Taxonomy\Models\TaxonomyTerm;

class FixTreeCommand extends Command
{
    protected $signature = 'taxonomy:fix-tree';

    protected $description = 'Fix tree for the package';

    public function handle(): void
    {
        $this->info('Checking tree...');
        $bool = TaxonomyTerm::isBroken();
        if (!$bool) {
            $this->info('Tree is not broken');
            return;
        }

        $this->info('Tree is broken. Fixing tree...');
        TaxonomyTerm::fixTree();
        $this->info('Tree fixed');
    }
}
