<?php

use Init\Auth\Features\Google\Support\GoogleCallbackRedirects;

it('wires production google callback redirect allowlist from the app env config', function (): void {
    putenv('GOOGLE_ALLOWED_CALLBACK_REDIRECTS=https://frontend.example/auth/google/callback, https://admin.example/auth/google/callback ');
    $_ENV['GOOGLE_ALLOWED_CALLBACK_REDIRECTS'] = 'https://frontend.example/auth/google/callback, https://admin.example/auth/google/callback ';
    $_SERVER['GOOGLE_ALLOWED_CALLBACK_REDIRECTS'] = 'https://frontend.example/auth/google/callback, https://admin.example/auth/google/callback ';

    app()->detectEnvironment(static fn (): string => 'production');

    $publishedConfig = require base_path('config/init-auth.php');
    config()->set('init-auth.google.allowed_callback_redirects', $publishedConfig['google']['allowed_callback_redirects']);

    expect(GoogleCallbackRedirects::allowedRedirects())->toBe([
        'https://frontend.example/auth/google/callback',
        'https://admin.example/auth/google/callback',
    ])
        ->and(GoogleCallbackRedirects::normalizeAllowedRedirectUrl('https://frontend.example/auth/google/callback?code=abc'))
        ->toBe('https://frontend.example/auth/google/callback?code=abc');
});
