<?php

use Init\Core\Database\PackageSeeder;
use Init\Core\Database\SeederRegistry;

// Очищаем реестр перед каждым тестом
beforeEach(function () {
  SeederRegistry::flush();
});

it('registers package if not exists', function () {
  SeederRegistry::registerIfNotExists('Core', [UserSeederStub::class]);

  $seeders = SeederRegistry::builder()->get();

  expect($seeders)
    ->toHaveCount(1)
    ->and($seeders[0])->toBe(UserSeederStub::class);
});

it('does not throw exception if package already exists', function () {
  SeederRegistry::register('Core', [UserSeederStub::class]);

  // Попытка зарегистрировать тот же пакет, но через registerIfNotExists
  // Это не должно вызвать исключение
  SeederRegistry::registerIfNotExists('Core', [UserSeederStub::class]);

  $seeders = SeederRegistry::builder()->get();

  expect($seeders)
    ->toHaveCount(1)
    ->and($seeders[0])->toBe(UserSeederStub::class);
});

it('does not overwrite existing registration', function () {
  SeederRegistry::register('Core', [UserSeederStub::class]);

  // Пытаемся зарегистрировать "другой" сидер под тем же именем пакета
  SeederRegistry::registerIfNotExists('Core', [PostSeederStub::class]);

  $seeders = SeederRegistry::builder()->get();

  // Должен остаться только UserSeederStub
  expect($seeders)
    ->toHaveCount(1)
    ->and($seeders[0])->toBe(UserSeederStub::class)
    ->and($seeders)->not->toContain(PostSeederStub::class);
});


/* --- STUBS (Заглушки для тестов) --- */

class UserSeederStub extends PackageSeeder {}

class PostSeederStub extends PackageSeeder {}
