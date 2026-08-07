<?php

return [
    'public_api' => [
        'enabled' => true,
        'prefix' => 'publications/v1',
        'middleware' => ['api'],
        'name_prefix' => 'publication.api.',
    ],

    'entities' => [
        'blog' => [
            'label' => [
                'en' => 'Blog',
                'ru' => 'Блог',
            ],
            'singular_label' => [
                'en' => 'Blog publication',
                'ru' => 'Публикация блога',
            ],
            'plural_label' => [
                'en' => 'Blog publications',
                'ru' => 'Публикации блога',
            ],
            'category_taxonomy_name' => [
                'en' => 'Blog categories',
                'ru' => 'Категории блога',
            ],
            'tag_taxonomy_name' => [
                'en' => 'Blog tags',
                'ru' => 'Теги блога',
            ],
            'comments_enabled' => true,
            'reaction_actor_mode' => 'auth',
        ],
        'news' => [
            'label' => [
                'en' => 'News',
                'ru' => 'Новости',
            ],
            'singular_label' => [
                'en' => 'News item',
                'ru' => 'Новость',
            ],
            'plural_label' => [
                'en' => 'News',
                'ru' => 'Новости',
            ],
            'category_taxonomy_name' => [
                'en' => 'News categories',
                'ru' => 'Категории новостей',
            ],
            'tag_taxonomy_name' => [
                'en' => 'News tags',
                'ru' => 'Теги новостей',
            ],
            'comments_enabled' => true,
            'reaction_actor_mode' => 'auth',
        ],
    ],
];
