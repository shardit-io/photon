<?php

namespace Init\Core\Database;

use Illuminate\Database\Seeder;

abstract class PackageSeeder extends Seeder
{
    public static function key(): string
    {
        return static::class;
    }

    public static function dependencies(): array
    {
        return [];
    }
}