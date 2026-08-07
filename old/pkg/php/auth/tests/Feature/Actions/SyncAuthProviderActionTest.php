<?php

use Init\Auth\Actions\SyncAuthProviderAction;
use Init\Auth\Enums\AuthProviderType;
use Init\Auth\Models\AuthProvider;
use Init\Auth\Models\User;

it('resolves SyncAuthProviderAction from the container', function () {
    expect(app(SyncAuthProviderAction::class))->toBeInstanceOf(SyncAuthProviderAction::class);
});

it('creates a provider link for the user', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $provider = app(SyncAuthProviderAction::class)->execute($user, AuthProviderType::Google, 'google-user-1');

    expect($provider)->toBeInstanceOf(AuthProvider::class)
        ->and($provider->user_id)->toBe($user->id)
        ->and($provider->provider)->toBe('google')
        ->and($provider->provider_id)->toBe('google-user-1');
});

it('updates the user provider id when the same provider slot changes', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    app(SyncAuthProviderAction::class)->execute($user, AuthProviderType::Google, 'google-user-1');
    $provider = app(SyncAuthProviderAction::class)->execute($user, AuthProviderType::Google, 'google-user-2');

    expect($provider->provider_id)->toBe('google-user-2')
        ->and(AuthProvider::query()->where('user_id', $user->id)->where('provider', 'google')->count())->toBe(1);
});

it('rejects a provider identity already linked to another user', function () {
    $first = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);
    $second = User::query()->create([
        'name' => 'Bob',
        'email' => 'bob@example.com',
        'password' => null,
    ]);

    app(SyncAuthProviderAction::class)->execute($first, AuthProviderType::Google, 'google-user-1');

    app(SyncAuthProviderAction::class)->execute($second, AuthProviderType::Google, 'google-user-1');
})->throws(LogicException::class, 'Auth provider already linked to another user.');
