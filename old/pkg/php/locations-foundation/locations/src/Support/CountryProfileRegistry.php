<?php

namespace Init\Locations\Support;

use Init\Locations\Contracts\CountryLocationProfile;
use Init\Locations\Exceptions\UnknownCountryLocationProfileException;

class CountryProfileRegistry
{
    public function resolve(string $countryCode): CountryLocationProfile
    {
        $countryCode = strtoupper(trim($countryCode));
        $config = config("locations.countries.{$countryCode}");

        if (! is_array($config) || ! is_string($config['profile'] ?? null)) {
            throw UnknownCountryLocationProfileException::forCountry($countryCode);
        }

        $profile = app($config['profile']);

        if (! $profile instanceof CountryLocationProfile) {
            throw UnknownCountryLocationProfileException::forCountry($countryCode);
        }

        return $profile;
    }
}
