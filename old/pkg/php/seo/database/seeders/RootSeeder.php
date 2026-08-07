<?php

namespace Init\Seo\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    public function run(): void
    {
        $this->call([
            DefaultSeoSeeder::class,
        ]);
    }
}
