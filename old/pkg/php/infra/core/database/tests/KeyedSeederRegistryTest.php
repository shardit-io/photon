<?php

use Init\Core\Database\Exceptions\Seeder\SeederCollisionException;
use Init\Core\Database\PackageSeeder;
use Init\Core\Database\SeederRegistry;

beforeEach(function () {
    SeederRegistry::flush();
});

it('can register seeders in default key', function () {
    SeederRegistry::register('Core', [UserSeederKeyStub::class]);

    $seeders = SeederRegistry::builder()->get();

    expect($seeders)
        ->toHaveCount(1)
        ->and($seeders[0])->toBe(UserSeederKeyStub::class);
});

it('can register seeders in specific key', function () {
    SeederRegistry::register('Core', [UserSeederKeyStub::class], 'tenant_1');

    // Default builder should be empty
    expect(SeederRegistry::builder()->get())->toBeEmpty();

    // Keyed builder should have it
    $seeders = SeederRegistry::builder('tenant_1')->get();
    expect($seeders)
        ->toHaveCount(1)
        ->and($seeders[0])->toBe(UserSeederKeyStub::class);
});

it('allows same package in different keys', function () {
    SeederRegistry::register('Core', [UserSeederKeyStub::class], 'tenant_1');
    SeederRegistry::register('Core', [UserSeederKeyStub::class], 'tenant_2');

    expect(SeederRegistry::builder('tenant_1')->get())->toHaveCount(1);
    expect(SeederRegistry::builder('tenant_2')->get())->toHaveCount(1);
});

it('throws collision exception within same key', function () {
    SeederRegistry::register('Core', [UserSeederKeyStub::class], 'tenant_1');

    expect(fn() => SeederRegistry::register('Core', [UserSeederKeyStub::class], 'tenant_1'))
        ->toThrow(SeederCollisionException::class);
});

it('throws collision exception if two packages register same seeder key in same registry key', function () {
    SeederRegistry::register('Pkg1', [UserSeederKeyStub::class], 'tenant_1');

    // DuplicateKeySeederKeyStub defines same key as UserSeederKeyStub
    expect(fn() => SeederRegistry::register('Pkg2', [DuplicateKeySeederKeyStub::class], 'tenant_1'))
        ->toThrow(SeederCollisionException::class);
});

/* --- STUBS --- */

class UserSeederKeyStub extends PackageSeeder {}

class DuplicateKeySeederKeyStub extends PackageSeeder
{
    public static function key(): string
    {
        return UserSeederKeyStub::class;
    }
}
