<?php

use Init\Locations\Support\Countries\KazakhstanCountryLocationProfile;

return [
    'storage_path' => storage_path('app/private/locations'),

    'download_timeout' => (int) env('LOCATIONS_DOWNLOAD_TIMEOUT', 1800),

    'remote_probe_timeout' => (int) env('LOCATIONS_REMOTE_PROBE_TIMEOUT', 20),

    'user_agent' => env('LOCATIONS_USER_AGENT', 'init-locations/1.0 (+https://init.red)'),

    'accept_language' => env('LOCATIONS_ACCEPT_LANGUAGE', 'ru,en;q=0.9'),

    'raw_schema' => env('LOCATIONS_RAW_SCHEMA', 'locations_raw'),

    'binaries' => [
        'osm2pgsql' => env('LOCATIONS_OSM2PGSQL_BINARY', 'osm2pgsql'),
    ],

    'osm2pgsql' => [
        'cache' => (int) env('LOCATIONS_OSM2PGSQL_CACHE', 1024),
        'extra_args' => array_values(array_filter(preg_split('/\s+/', (string) env('LOCATIONS_OSM2PGSQL_EXTRA_ARGS', '')) ?: [])),
    ],

    'resolver' => [
        'nearest_fallback_types' => ['city'],
    ],

    'countries' => [
        'KZ' => [
            'profile' => KazakhstanCountryLocationProfile::class,
            'extract_url' => env('LOCATIONS_KZ_EXTRACT_URL', 'https://download.geofabrik.de/asia/kazakhstan-latest.osm.pbf'),
        ],
    ],
];
