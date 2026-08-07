<?php

return [
    'embeddings' => [
        'provider' => env('VECTOR_INDEXING_PROVIDER', 'openai'),
        'model' => env('VECTOR_INDEXING_MODEL', 'text-embedding-3-small'),
        'dimensions' => (int) env('VECTOR_INDEXING_DIMENSIONS', 1536),
        'cache' => env('VECTOR_INDEXING_CACHE', true),
        'cache_seconds' => env('VECTOR_INDEXING_CACHE_SECONDS'),
    ],

    'qdrant' => [
        'vector_name' => env('VECTOR_INDEXING_QDRANT_VECTOR_NAME', 'content'),
        'distance' => env('VECTOR_INDEXING_QDRANT_DISTANCE', 'cosine'),
    ],

    'sync' => [
        'schedule_enabled' => env('VECTOR_INDEXING_SCHEDULE_ENABLED'),
        'scan_chunk' => (int) env('VECTOR_INDEXING_SCAN_CHUNK', 1000),
        'claim_chunk' => (int) env('VECTOR_INDEXING_CLAIM_CHUNK', 500),
        'job_chunk' => (int) env('VECTOR_INDEXING_JOB_CHUNK', 50),
        'embedding_chunk' => (int) env('VECTOR_INDEXING_EMBEDDING_CHUNK', 50),
        'stale_reservation_seconds' => (int) env('VECTOR_INDEXING_STALE_RESERVATION_SECONDS', 900),
        'queue_connection' => env('VECTOR_INDEXING_QUEUE_CONNECTION', env('QUEUE_CONNECTION')),
        'queue' => env('VECTOR_INDEXING_QUEUE', 'default'),
        'batch_name_prefix' => env('VECTOR_INDEXING_BATCH_NAME_PREFIX', 'vector-indexing'),
    ],

    'search' => [
        'default_limit' => (int) env('VECTOR_INDEXING_SEARCH_LIMIT', 10),
    ],
];
