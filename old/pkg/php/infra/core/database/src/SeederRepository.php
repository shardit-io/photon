<?php

namespace Init\Core\Database;

use Init\Core\Database\Exceptions\Seeder\SeederCollisionException;
use InvalidArgumentException;

class SeederRepository
{
    /** @var array<string, string> Key => ClassName */
    private array $seedersByKey = [];

    /** @var array<string, array<string>> PackageName => List of Keys */
    private array $keysByPackage = [];

    /**
     * Регистрация сидеров пакета в этом репозитории.
     *
     * @param string $packageName Уникальное имя пакета
     * @param array<class-string<PackageSeeder>> $seederClasses
     * @throws SeederCollisionException
     */
    public function register(string $packageName, array $seederClasses): void
    {
        if (isset($this->keysByPackage[$packageName])) {
            throw new SeederCollisionException(
                "Package '{$packageName}' is already registered in this repository."
            );
        }

        $this->keysByPackage[$packageName] = [];

        foreach ($seederClasses as $class) {
            if (!is_subclass_of($class, PackageSeeder::class)) {
                throw new InvalidArgumentException("Class {$class} must extend " . PackageSeeder::class);
            }

            $key = $class::key();

            // Проверка коллизии ключей (даже если неймспейсы разные, но ключи одинаковые)
            if (isset($this->seedersByKey[$key])) {
                $existingClass = $this->seedersByKey[$key];
                throw new SeederCollisionException(
                    "Seeder key '{$key}' is already registered by '{$existingClass}'. Cannot register '{$class}'."
                );
            }

            $this->seedersByKey[$key] = $class;
            $this->keysByPackage[$packageName][] = $key;
        }
    }

    /**
     * Создает билдер для получения списка сидеров из этого репозитория.
     */
    public function builder(): SeederGraphBuilder
    {
        return new SeederGraphBuilder($this->seedersByKey, $this->keysByPackage);
    }

    public function hasPackage(string $packageName): bool
    {
        return isset($this->keysByPackage[$packageName]);
    }

    public function flush(): void
    {
        $this->seedersByKey = [];
        $this->keysByPackage = [];
    }
}
