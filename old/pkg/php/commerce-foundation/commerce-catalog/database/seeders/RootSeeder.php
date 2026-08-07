<?php

namespace Init\Commerce\Catalog\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    public function run(): void
    {
        if (app()->isProduction() || ! config('commerce_catalog.seed_demo_data', true)) {
            return;
        }

        $this->call([
            DemoCatalogPriceRuleSeeder::class,
            DemoCatalogItemSeeder::class,
        ]);
    }
}
