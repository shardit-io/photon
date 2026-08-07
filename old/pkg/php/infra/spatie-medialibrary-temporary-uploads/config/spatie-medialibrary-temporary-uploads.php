<?php

return [
    'route_prefix' => 'api/temporary-uploads/v1',
    'middleware' => ['api', 'auth:sanctum'],
    'authorizer' => \Init\Spatie\MediaLibrary\TemporaryUploads\Authorization\AllowAllTemporaryUploadAuthorizer::class,
    'disk' => env('TEMPORARY_UPLOADS_DISK', config('media-library.disk_name', 'public')),
    'collection' => 'temporary-uploads',
    'ttl_hours' => 24 * 30,
    'max_file_size_kb' => 20 * 1024,
    'allowed_mimetypes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
        'image/gif',
        'image/svg+xml',
    ],
];
