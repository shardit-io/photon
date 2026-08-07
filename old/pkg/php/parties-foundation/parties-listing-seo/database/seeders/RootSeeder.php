<?php

namespace Init\Parties\Listing\Seo\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    public static function dependencies(): array
    {
        return ['init/seo', 'init/parties-listing'];
    }

    public function run(): void
    {
        $this->call([
            DefaultPartyListingSeoTemplatesSeeder::class,
        ]);
    }
}
