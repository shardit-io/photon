<?php

namespace Init\Publication\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Publication\Actions\SyncPublicationTaxonomiesAction;

class RootSeeder extends PackageSeeder
{
    public function run(): void
    {
        app(SyncPublicationTaxonomiesAction::class)->handle();

        $this->call([
            DemoPublicationsSeeder::class,
        ]);
    }
}
