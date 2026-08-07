<?php

return [
    'collections' => [
        'locations' => env('LOCATIONS_VECTOR_INDEXING_LOCATIONS_COLLECTION', 'locations'),
        'countries' => env('LOCATIONS_VECTOR_INDEXING_COUNTRIES_COLLECTION', 'location_countries'),
    ],
];
