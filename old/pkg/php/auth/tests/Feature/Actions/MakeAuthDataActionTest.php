<?php

use Init\Auth\Actions\MakeAuthDataAction;
use Init\Auth\Data\AuthData;
use Init\Auth\Models\Role;
use Init\Auth\Models\User;

it('resolves MakeAuthDataAction from the container', function () {
    expect(app(MakeAuthDataAction::class))->toBeInstanceOf(MakeAuthDataAction::class);
});

it('creates a bearer token and includes user and role payloads', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $role = Role::query()->create([
        'name' => 'partner',
        'label' => 'Партнер',
        'guard_name' => 'web',
    ]);
    $user->assignRole($role);

    $auth = app(MakeAuthDataAction::class)->execute($user);

    expect($auth)->toBeInstanceOf(AuthData::class)
        ->and($auth->token)->not->toBeEmpty()
        ->and($auth->user->email)->toBe('alice@example.com')
        ->and($auth->roles->first()->name)->toBe('partner')
        ->and($auth->roles->first()->label)->toBe('Партнер')
        ->and($user->tokens()->count())->toBe(1);
});
