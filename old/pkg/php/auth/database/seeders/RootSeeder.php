<?php

namespace Init\Auth\Database\Seeders;

use Init\Auth\Database\Seeders\Role\RoleSeeder;
use Init\Auth\Database\Seeders\UserSeeder;
use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
        ]);
    }
}
