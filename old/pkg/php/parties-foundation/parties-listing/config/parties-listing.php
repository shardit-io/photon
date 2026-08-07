<?php

use Init\Parties\Listing\Database\Seeders\CategorySeederDataProvider;

return [
    // Extend `base class` or set `null` to disable
    'category_taxonomy_data_provider' => CategorySeederDataProvider::class,
    'engagement' => [
        'comments_enabled' => true,
        'reaction_actor_mode' => 'auth_or_session',
        'top_level_rating_required' => true,
        'top_level_images_enabled' => true,
        'reply_images_enabled' => false,
    ],
];
