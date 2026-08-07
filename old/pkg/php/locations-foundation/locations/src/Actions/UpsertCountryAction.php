<?php

namespace Init\Locations\Actions;

use Init\Locations\Contracts\CountryLocationProfile;
use Init\Locations\Models\LocationCountry;

class UpsertCountryAction
{
    public function execute(CountryLocationProfile $profile): LocationCountry
    {
        $country = $profile->country();

        return LocationCountry::query()->updateOrCreate(
            ['code' => strtoupper($profile->code())],
            [
                'name' => $country['name'],
                'native_name' => $country['native_name'] ?? null,
                'flag' => $country['flag'] ?? null,
                'extract_url' => $profile->extractUrl(),
            ],
        );
    }
}
