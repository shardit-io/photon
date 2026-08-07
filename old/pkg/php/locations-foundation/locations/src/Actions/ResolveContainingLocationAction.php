<?php

namespace Init\Locations\Actions;

use Init\Locations\Models\Location;
use Init\Locations\Models\LocationCountry;

class ResolveContainingLocationAction
{
    public function execute(float $latitude, float $longitude, string $type, ?string $countryCode = null): ?Location
    {
        return Location::query()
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
            ->whereRaw('geom IS NOT NULL')
            ->whereRaw(
                'ST_Covers(geom, ST_SetSRID(ST_Point(?, ?), 4326))',
                [$longitude, $latitude],
            )
            ->orderByRaw('ST_Area(geom::geography) ASC')
            ->first();
    }
}
