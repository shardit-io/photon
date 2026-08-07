<?php

use Init\Auth\Actions\SyncUserRoleAction;
use Init\Auth\Models\Permission;
use Init\Auth\Models\Role;
use Init\Auth\Models\User;

it('resolves SyncUserRoleAction from the container', function () {
    expect(app(SyncUserRoleAction::class))->toBeInstanceOf(SyncUserRoleAction::class);
});

it('assigns a partner role and grants partner permission', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $resolved = app(SyncUserRoleAction::class)->execute($user, ' partner ');

    expect($resolved->hasRole('partner'))->toBeTrue()
        ->and(Role::query()->where('name', 'partner')->where('label', 'Партнер')->exists())->toBeTrue()
        ->and(Permission::query()->where('name', 'partner')->where('label', 'Партнер')->exists())->toBeTrue();
});

it('assigns a parent role without partner permission', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $resolved = app(SyncUserRoleAction::class)->execute($user, 'parent');

    expect($resolved->hasRole('parent'))->toBeTrue()
        ->and(Role::query()->where('name', 'parent')->where('label', 'Родитель')->exists())->toBeTrue()
        ->and(Permission::query()->where('name', 'partner')->exists())->toBeFalse();
});

it('rejects unsupported roles', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    app(SyncUserRoleAction::class)->execute($user, 'admin');
})->throws(RuntimeException::class, 'Unsupported role');

it('rejects changing an existing user to a conflicting role', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    app(SyncUserRoleAction::class)->execute($user, 'parent');
    app(SyncUserRoleAction::class)->execute($user, 'partner');
})->throws(RuntimeException::class);
