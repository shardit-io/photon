<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\DB;
use Init\Locations\Exceptions\UnsupportedLocationsDatabaseException;

class EnsurePostgisExtensionAction
{
    public function execute(): void
    {
        $driver = DB::getDriverName();

        if ($driver !== 'pgsql') {
            throw UnsupportedLocationsDatabaseException::forDriver($driver);
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        DB::statement('CREATE EXTENSION IF NOT EXISTS hstore');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
    }
}
