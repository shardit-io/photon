<?php

namespace Init\TaxonomySeo\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    public static function dependencies(): array
    {
        return ['init/seo', 'init/taxonomy'];
    }

    public function run(): void
    {
        $this->call([
            DefaultTaxonomySeoTemplatesSeeder::class,
        ]);
    }
}
