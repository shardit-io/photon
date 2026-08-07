<?php

namespace Init\Locations\Support\Countries;

use Init\Locations\Contracts\CountryLocationProfile;

class KazakhstanCountryLocationProfile implements CountryLocationProfile
{
    public function code(): string
    {
        return 'KZ';
    }

    public function country(): array
    {
        return [
            'name' => 'Kazakhstan',
            'native_name' => 'Казахстан',
            'flag' => '🇰🇿',
        ];
    }

    public function extractUrl(): string
    {
        return (string) config('locations.countries.KZ.extract_url', 'https://download.geofabrik.de/asia/kazakhstan-latest.osm.pbf');
    }

    public function normalizationRules(): array
    {
        return [
            [
                'name' => 'admin_cities',
                'type' => 'city',
                'source' => 'polygon',
                'where' => "boundary = 'administrative' AND admin_level = '4' AND COALESCE(place, tags->'place', '') = 'city' AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru', 'official_name:ru'],
                'native_name_tags' => ['name:kk', 'official_name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
            [
                'name' => 'regions',
                'type' => 'region',
                'source' => 'polygon',
                'where' => "boundary = 'administrative' AND admin_level = '4' AND COALESCE(place, tags->'place', '') <> 'city' AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru', 'official_name:ru'],
                'native_name_tags' => ['name:kk', 'official_name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
            [
                'name' => 'districts',
                'type' => 'district',
                'source' => 'polygon',
                'where' => "boundary = 'administrative' AND admin_level IN ('6', '7', '8') AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru', 'official_name:ru'],
                'native_name_tags' => ['name:kk', 'official_name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
            [
                'name' => 'cities',
                'type' => 'city',
                'source' => 'point',
                'where' => "place = 'city' AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru'],
                'native_name_tags' => ['name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'skip_if_name_exists_for_types' => ['city'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
            [
                'name' => 'towns',
                'type' => 'town',
                'source' => 'point',
                'where' => "place = 'town' AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru'],
                'native_name_tags' => ['name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
            [
                'name' => 'villages',
                'type' => 'village',
                'source' => 'point',
                'where' => "place = 'village' AND COALESCE(name, tags->'name', '') <> ''",
                'name_tags' => ['name:ru'],
                'native_name_tags' => ['name:kk'],
                'allowed_name_tags' => ['name:ru', 'official_name:ru', 'name:kk', 'official_name:kk', 'name:en', 'official_name:en'],
                'searchable' => true,
                'require_allowed_name_script' => true,
            ],
        ];
    }

    public function parentResolutionMap(): array
    {
        return [
            'city' => ['region'],
            'district' => ['city', 'region'],
            'town' => ['district', 'city', 'region'],
            'village' => ['district', 'city', 'region'],
        ];
    }
}
