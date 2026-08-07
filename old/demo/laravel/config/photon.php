<?php

use App\Photon\AppPhotonAuthorizer;
use App\Photon\Documents\HomePhotonDocumentDefinition;
use App\Photon\Documents\NotFoundPhotonDocumentDefinition;
use Init\Photon\Assets\MediaLibraryPhotonAssetResolver;

return [
    'route_prefix' => 'api/photon/v1',
    'middleware' => ['api'],
    'manage_middleware' => ['auth:sanctum'],
    'authorizer' => AppPhotonAuthorizer::class,
    'asset_resolver' => MediaLibraryPhotonAssetResolver::class,
    'asset_collection' => 'photon-assets',
    'asset_disk' => env('PHOTON_ASSET_DISK', config('media-library.disk_name', config('filesystems.default'))),
    'documents' => [
        'home' => HomePhotonDocumentDefinition::class,
        'notFound' => NotFoundPhotonDocumentDefinition::class,
    ],
    'integrations' => [],
    'profile_seeding' => [
        'enabled' => true,
        'name' => 'Aurora Current',
        'key' => 'aurora-current',
        'activate' => true,
        'source' => [
            'type' => 'preset',
            'source_id' => 'aurora-current',
        ],
    ],
];
