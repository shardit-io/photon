<?php

use App\TemporaryUploads\AppTemporaryUploadAuthorizer;

return [
    'authorizer' => AppTemporaryUploadAuthorizer::class,
    'allowed_mimetypes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
        'image/gif',
        'image/svg+xml',
    ],
];
