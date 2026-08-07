<?php

return [
    'collections' => [
        'terms' => env('TAXONOMY_VECTOR_INDEXING_TERMS_COLLECTION', 'taxonomy_terms'),
    ],
    'text' => [
        'term_description_clip' => (int) env('TAXONOMY_VECTOR_INDEXING_TERM_DESCRIPTION_CLIP', 500),
        'term_children_names_clip' => (int) env('TAXONOMY_VECTOR_INDEXING_TERM_CHILDREN_NAMES_CLIP', 500),
    ],
];
