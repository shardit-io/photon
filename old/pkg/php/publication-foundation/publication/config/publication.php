<?php

return [
    'public_api' => [
        'enabled' => false,
        'prefix' => 'publications/v1',
        'middleware' => ['api'],
        'name_prefix' => 'publication.api.',
    ],

    'studio_api' => [
        'enabled' => true,
        'prefix' => 'publication-studio/v1',
        'middleware' => ['api', 'auth:sanctum'],
        'name_prefix' => 'publication.studio.',
    ],

    'entities' => [
        'blog' => [
            'label' => 'Блог',
            'singular_label' => 'Публикация блога',
            'plural_label' => 'Публикации блога',
            'category_taxonomy_name' => 'Категории блога',
            'tag_taxonomy_name' => 'Теги блога',
            'comments_enabled' => true,
            'reaction_actor_mode' => 'auth',
        ],
        'news' => [
            'label' => 'Новости',
            'singular_label' => 'Новость',
            'plural_label' => 'Новости',
            'category_taxonomy_name' => 'Категории новостей',
            'tag_taxonomy_name' => 'Теги новостей',
            'comments_enabled' => true,
            'reaction_actor_mode' => 'auth',
        ],
    ],
];
