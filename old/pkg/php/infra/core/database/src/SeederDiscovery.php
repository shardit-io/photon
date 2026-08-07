<?php

namespace Init\Core\Database;

use Illuminate\Database\Seeder;

class SeederDiscovery extends Seeder
{
    public function run(): void
    {
        $seeders = SeederRegistry::builder()->get();
        $this->call($seeders);
    }
}