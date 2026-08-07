<?php

namespace Init\Locations\Exceptions;

use RuntimeException;

class UnknownCountryLocationProfileException extends RuntimeException
{
    public static function forCountry(string $countryCode): self
    {
        return new self(sprintf('No country location profile configured for "%s".', strtoupper($countryCode)));
    }
}
