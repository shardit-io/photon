<?php

return [
    'collections' => [
        'publications' => env('PUBLICATION_VECTOR_INDEXING_PUBLICATIONS_COLLECTION', 'publications'),
    ],
    'text' => [
        'excerpt_clip' => (int) env('PUBLICATION_VECTOR_INDEXING_EXCERPT_CLIP', 500),
        'content_clip' => (int) env('PUBLICATION_VECTOR_INDEXING_CONTENT_CLIP', 4000),
    ],
];
