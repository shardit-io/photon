<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\DB;

class EnsureRawSchemaAction
{
    public function execute(?string $schema = null): string
    {
        $schema ??= (string) config('locations.raw_schema', 'locations_raw');

        DB::statement(sprintf('CREATE SCHEMA IF NOT EXISTS %s', $this->quoteIdentifier($schema)));

        return $schema;
    }

    private function quoteIdentifier(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
