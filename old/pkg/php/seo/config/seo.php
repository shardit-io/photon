<?php

return [
    'frontend_url' => env('APP_FRONTEND_URL', env('APP_URL')),
    'errors_log_path' => env('SEO_ERRORS_LOG_PATH', storage_path('logs/seo_errors.log')),
];
