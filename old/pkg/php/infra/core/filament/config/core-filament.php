<?php

$defaultPanelId = 'admin';

return [
    'default_panel_id' => $defaultPanelId,
    'use_default_panel_provider' => true,

    // Define default sort order for resources
    'navigation_sort' => [
        // Your panel id
        $defaultPanelId => [
            // Your resource classes here
        ],
    ]
];
