<?php

use Init\Auth\Actions\BuildGoogleProviderAction;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

it('resolves BuildGoogleProviderAction from the container', function () {
    expect(app(BuildGoogleProviderAction::class))->toBeInstanceOf(BuildGoogleProviderAction::class);
});

it('builds a stateless google provider with configured credentials and scopes', function () {
    config()->set('init-auth.google.client_id', 'client-id');
    config()->set('init-auth.google.client_secret', 'client-secret');
    config()->set('init-auth.google.redirect', '/api/auth/v1/google/callback');
    config()->set('init-auth.google.scopes', ['openid', 'email']);
    URL::forceRootUrl('https://backend.test');
    URL::forceScheme('https');

    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('scopes')
        ->once()
        ->with(['openid', 'email'])
        ->andReturnSelf();
    $provider->shouldReceive('stateless')
        ->once()
        ->andReturnSelf();

    Socialite::shouldReceive('buildProvider')
        ->once()
        ->with(GoogleProvider::class, [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'redirect' => 'https://backend.test/api/auth/v1/google/callback',
        ])
        ->andReturn($provider);

    expect(app(BuildGoogleProviderAction::class)->execute())->toBe($provider);
});
