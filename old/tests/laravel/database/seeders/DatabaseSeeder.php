<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Init\Core\Database\SeederRegistry;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(
            SeederRegistry::builder()->get(),
        );
    }
}
