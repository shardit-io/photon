<?php

namespace Init\LocationsVectorIndexing\Support;

class LocationsVectorIndexingConfig
{
    public function locationsCollection(): string
    {
        return (string) config('locations-vector-indexing.collections.locations', 'locations');
    }

    public function countriesCollection(): string
    {
        return (string) config('locations-vector-indexing.collections.countries', 'location_countries');
    }
}
