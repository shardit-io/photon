<?php

return [
    'models' => [
        'user' => \Init\Auth\Models\User::class,
        'role' => \Init\Auth\Models\Role::class,
        'permission' => \Init\Auth\Models\Permission::class,
    ],

    'actions' => [
        'credentials' => [
            'login' => \Init\Auth\Features\Credentials\Actions\LoginAction::class,
            'register' => \Init\Auth\Features\Credentials\Actions\RegisterAction::class,
            'restore_send' => \Init\Auth\Features\Credentials\Actions\RestoreSendAction::class,
            'restore_password' => \Init\Auth\Features\Credentials\Actions\RestorePasswordAction::class,
        ],
        'google' => [
            'redirect' => \Init\Auth\Features\Google\Actions\RedirectAction::class,
            'callback' => \Init\Auth\Features\Google\Actions\CallbackAction::class,
        ],
        'authorized' => [
            'me' => \Init\Auth\Features\Authorized\Actions\MeAction::class,
            'logout' => \Init\Auth\Features\Authorized\Actions\LogoutAction::class,
            'logout_all' => \Init\Auth\Features\Authorized\Actions\LogoutAllAction::class,
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/api/auth/v1/google/callback'),
        'scopes' => ['openid', 'profile', 'email'],
        'allowed_callback_redirects' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', (string) env('GOOGLE_ALLOWED_CALLBACK_REDIRECTS', '')),
        ))),
    ],

    'seeders' => [
        'role_data_factory' => \Init\Auth\Database\Seeders\Role\DefaultRoleSeederDataFactory::class,
    ],

    'su_permission' => 'su',

    'filament' => [
        'register_in_panels' => ['admin'],
    ],

    'debug' => [
        'web_routes_enabled' => env('APP_ENV') === 'local' || env('APP_ENV') === 'development',
    ],

    'photon_localization_manifest' => [
        'auth-photon::auth-account-shell' => [
            'localized' => [
                'body',
                'eyebrow',
                'signInLabel',
                'signedOutBody',
                'signedOutTitle',
                'title',
            ],
            'shared' => [
                'disabledTabIds',
            ],
        ],
        'auth-photon::auth-account-overview' => [
            'localized' => [
                'statusLabel',
            ],
            'shared' => [],
        ],
        'auth-photon::auth-page' => [
            'localized' => [
                'actionLabel',
                'body',
                'eyebrow',
                'title',
            ],
            'shared' => [
                'route',
            ],
        ],
    ],
];
