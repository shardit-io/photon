<?php

namespace Init\Locations\Exceptions;

use RuntimeException;

class UnsupportedLocationsDatabaseException extends RuntimeException
{
    public static function forDriver(string $driver): self
    {
        return new self(sprintf('init/locations requires the pgsql driver, got "%s".', $driver));
    }
}
