<?php

namespace Init\Locations\Actions;

use Init\Locations\Models\Location;
use Init\Locations\Models\LocationCountry;

class FindNearestLocationAction
{
    public function execute(float $latitude, float $longitude, string $type, ?string $countryCode = null): ?Location
    {
        return Location::query()
            ->searchable()
            ->when(
                $countryCode !== null,
                fn ($query) => $query->whereIn(
                    'country_id',
                    LocationCountry::query()
                        ->where('code', strtoupper($countryCode))
                        ->select('id')
                )
            )
            ->where('type', $type)
            ->whereRaw('center IS NOT NULL')
            ->orderByRaw(
                'ST_DistanceSphere(center, ST_SetSRID(ST_Point(?, ?), 4326)) ASC',
                [$longitude, $latitude],
            )
            ->first();
    }
}
