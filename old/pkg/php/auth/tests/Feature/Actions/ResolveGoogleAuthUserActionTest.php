<?php

use Init\Auth\Actions\ResolveGoogleAuthUserAction;
use Init\Auth\Models\AuthProvider;
use Init\Auth\Models\User;
use Laravel\Socialite\Two\User as SocialiteUser;

function resolveGoogleAuthActionUser(
    string $id = 'google-user-1',
    string $email = 'alice@example.com',
    string $name = 'Alice Cooper',
): SocialiteUser {
    return (new SocialiteUser())
        ->setRaw([
            'sub' => $id,
            'email' => $email,
            'email_verified' => true,
            'name' => $name,
        ])
        ->map([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'avatar' => null,
        ]);
}

it('resolves ResolveGoogleAuthUserAction from the container', function () {
    expect(app(ResolveGoogleAuthUserAction::class))->toBeInstanceOf(ResolveGoogleAuthUserAction::class);
});

it('creates a passwordless verified user and links the google provider', function () {
    $user = app(ResolveGoogleAuthUserAction::class)->execute(resolveGoogleAuthActionUser());

    expect($user->email)->toBe('alice@example.com')
        ->and($user->name)->toBe('Alice Cooper')
        ->and($user->password)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);
});

it('links an existing user by email and synchronizes trusted google profile fields', function () {
    $user = User::query()->create([
        'name' => 'Stale Name',
        'email' => 'alice@example.com',
        'password' => null,
        'email_verified_at' => null,
    ]);

    $resolved = app(ResolveGoogleAuthUserAction::class)->execute(resolveGoogleAuthActionUser());

    expect($resolved->is($user))->toBeTrue();

    $user->refresh();

    expect($user->name)->toBe('Alice Cooper')
        ->and($user->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);
});

it('synchronizes trusted google profile fields for an already linked provider user', function () {
    $user = User::query()->create([
        'name' => 'Stale Name',
        'email' => 'alice@example.com',
        'password' => null,
        'email_verified_at' => null,
    ]);

    AuthProvider::query()->create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
        'created_at' => now(),
    ]);

    $resolved = app(ResolveGoogleAuthUserAction::class)->execute(resolveGoogleAuthActionUser());

    expect($resolved->is($user))->toBeTrue();

    $user->refresh();

    expect($user->name)->toBe('Alice Cooper')
        ->and($user->email_verified_at)->not->toBeNull();
});

it('is idempotent when google identity rows already exist from a concurrent callback', function () {
    $first = app(ResolveGoogleAuthUserAction::class)->execute(resolveGoogleAuthActionUser());
    $second = app(ResolveGoogleAuthUserAction::class)->execute(resolveGoogleAuthActionUser());

    expect($second->is($first))->toBeTrue()
        ->and(User::query()->where('email', 'alice@example.com')->count())->toBe(1)
        ->and(AuthProvider::query()->where('provider', 'google')->where('provider_id', 'google-user-1')->count())->toBe(1);
});
