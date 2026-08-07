<?php

use Init\Core\Database\Exceptions\Seeder\BrokenDependencyGraphException;
use Init\Core\Database\Exceptions\Seeder\CircularDependencyException;
use Init\Core\Database\Exceptions\Seeder\SeederCollisionException;
use Init\Core\Database\Exceptions\Seeder\MissingDependencyException;
use Init\Core\Database\PackageSeeder;
use Init\Core\Database\SeederRegistry;

// Очищаем реестр перед каждым тестом
beforeEach(function () {
    SeederRegistry::flush();
});

it('registers seeders and retrieves them', function () {
    SeederRegistry::register('Core', [UserSeederStub::class]);

    $seeders = SeederRegistry::builder()->get();

    expect($seeders)
        ->toHaveCount(1)
        ->and($seeders[0])->toBe(UserSeederStub::class);
});

it('sorts dependencies correctly (User -> Post)', function () {
    // Регистрируем в обратном порядке
    SeederRegistry::register('Blog', [PostSeederStub::class]); // Зависит от User
    SeederRegistry::register('Core', [UserSeederStub::class]);

    $seeders = SeederRegistry::builder()->get();

    expect($seeders)->toBe([
        UserSeederStub::class,
        PostSeederStub::class,
    ]);
});

it('resolves package dependencies', function () {
    // SettingsSeeder зависит от всего пакета 'Core'
    SeederRegistry::register('Core', [UserSeederStub::class]);
    SeederRegistry::register('Settings', [SettingsSeederStub::class]);

    $seeders = SeederRegistry::builder()->get();

    expect($seeders)->toBe([
        UserSeederStub::class,
        SettingsSeederStub::class,
    ]);
});

it('throws exception on duplicate package registration', function () {
    SeederRegistry::register('Core', [UserSeederStub::class]);

    expect(fn() => SeederRegistry::register('Core', [UserSeederStub::class]))
        ->toThrow(SeederCollisionException::class, "Package 'Core' is already registered");
});

it('throws exception on duplicate key collision between different classes', function () {
    SeederRegistry::register('Pkg1', [UserSeederStub::class]);

    // DuplicateKeySeederStub имеет тот же ключ, что и UserSeederStub
    expect(fn() => SeederRegistry::register('Pkg2', [DuplicateKeySeederStub::class]))
        ->toThrow(SeederCollisionException::class);
});

it('throws exception on circular dependency', function () {
    SeederRegistry::register('Loop', [
        LoopASeederStub::class,
        LoopBSeederStub::class
    ]);

    expect(fn() => SeederRegistry::builder()->get())
        ->toThrow(CircularDependencyException::class);
});

it('can exclude packages and keys', function () {
    SeederRegistry::register('Core', [UserSeederStub::class]);
    SeederRegistry::register('Blog', [PostSeederStub::class]);

    // Исключаем PostSeeder
    $seeders = SeederRegistry::builder()
        ->excludeKeys([PostSeederStub::class])
        ->get();

    // ИСПРАВЛЕНО ЗДЕСЬ:
    // Убрали ->first(), используем проверку массива целиком или доступ по индексу
    expect($seeders)
        ->toHaveCount(1)
        ->and($seeders[0])->toBe(UserSeederStub::class);
});

it('throws exception if excluded seeder is required by another', function () {
    SeederRegistry::register('Core', [UserSeederStub::class]);
    SeederRegistry::register('Blog', [PostSeederStub::class]); // Post требует User

    // Пытаемся исключить пакет Core, но Post от него зависит
    expect(fn() => SeederRegistry::builder()->excludePackages(['Core'])->get())
        ->toThrow(BrokenDependencyGraphException::class);
});

it('throws exception if dependency is missing entirely', function () {
    SeederRegistry::register('Blog', [PostSeederStub::class]); 
    // UserSeederStub НЕ зарегистрирован, но Post его требует

    expect(fn() => SeederRegistry::builder()->get())
        ->toThrow(MissingDependencyException::class);
});

/* --- STUBS (Заглушки для тестов) --- */

class UserSeederStub extends PackageSeeder {}

class PostSeederStub extends PackageSeeder
{
    public static function dependencies(): array
    {
        return [UserSeederStub::class];
    }
}

class SettingsSeederStub extends PackageSeeder
{
    public static function dependencies(): array
    {
        return ['Core']; // Зависимость от имени пакета
    }
}

class DuplicateKeySeederStub extends PackageSeeder
{
    public static function key(): string
    {
        return UserSeederStub::class; // Имитация коллизии
    }
}

class LoopASeederStub extends PackageSeeder
{
    public static function dependencies(): array
    {
        return [LoopBSeederStub::class];
    }
}

class LoopBSeederStub extends PackageSeeder
{
    public static function dependencies(): array
    {
        return [LoopASeederStub::class];
    }
}