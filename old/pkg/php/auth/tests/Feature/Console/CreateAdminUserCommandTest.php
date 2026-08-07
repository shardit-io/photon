<?php

use Init\Auth\Commands\CreateAdminUserCommand;
use Init\Auth\Database\Seeders\Role\RoleSeeder;
use Init\Auth\Models\User;

it('creates admin user from artisan command', function () {
    $this->seed(RoleSeeder::class);

    $this->artisan(CreateAdminUserCommand::NAME)
        ->expectsQuestion('Admin email', 'admin@example.com')
        ->expectsOutput('Admin user saved.')
        ->expectsOutputToContain('email: admin@example.com')
        ->expectsOutputToContain('password: ')
        ->assertSuccessful();

    /** @var User $user */
    $user = User::query()->where('email', 'admin@example.com')->firstOrFail();

    expect($user->name)->toBe('Admin');
    expect($user->hasRole('admin'))->toBeTrue();
    expect($user->password)->not->toBeEmpty();
});
