<?php

namespace Init\Parties\Listing\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            CategoryTermsSeeder::class
        ]);
    }
}
