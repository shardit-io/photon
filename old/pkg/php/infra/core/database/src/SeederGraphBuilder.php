<?php

namespace Init\Core\Database;

use Init\Core\Database\Exceptions\Seeder\BrokenDependencyGraphException;
use Init\Core\Database\Exceptions\Seeder\CircularDependencyException;
use Init\Core\Database\Exceptions\Seeder\MissingDependencyException;

final class SeederGraphBuilder
{
    private array $excludedKeys = [];
    private array $result = [];
    private array $visited = []; // 'visiting', 'visited'

    public function __construct(
        private readonly array $seedersByKey,
        private readonly array $keysByPackage
    ) {}

    public function excludePackages(array $packageNames): self
    {
        foreach ($packageNames as $pkg) {
            if (isset($this->keysByPackage[$pkg])) {
                foreach ($this->keysByPackage[$pkg] as $key) {
                    $this->excludedKeys[$key] = true;
                }
            }
        }
        return $this;
    }

    public function excludeKeys(array $keys): self
    {
        foreach ($keys as $key) {
            $this->excludedKeys[$key] = true;
        }
        return $this;
    }

    /**
     * @return array<class-string> Отсортированный список классов
     * @throws BrokenDependencyGraphException
     * @throws CircularDependencyException
     * @throws MissingDependencyException
     */
    public function get(): array
    {
        $this->result = [];
        $this->visited = [];

        // 1. Определяем рабочий набор (все минус исключенные)
        $activeKeys = array_diff_key($this->seedersByKey, $this->excludedKeys);

        // 2. Валидация: Проверяем, не сломали ли мы граф исключениями
        $this->validateGraphIntegrity($activeKeys);

        // 3. Топологическая сортировка
        foreach ($activeKeys as $key => $class) {
            $this->visit($key);
        }

        return $this->result;
    }

    private function validateGraphIntegrity(array $activeKeys): void
    {
        foreach ($activeKeys as $key => $class) {
            /** @var PackageSeeder $class */
            $deps = $class::dependencies();

            foreach ($deps as $dep) {
                // Разворачиваем зависимость (это может быть ключ или пакет)
                $resolvedKeys = $this->resolveDependencyToKeys($dep);

                foreach ($resolvedKeys as $reqKey) {
                    // Если зависимый ключ был исключен
                    if (isset($this->excludedKeys[$reqKey])) {
                        throw new BrokenDependencyGraphException(
                            "Seeder '{$key}' depends on '{$reqKey}', but '{$reqKey}' (or its package) was explicitly excluded."
                        );
                    }
                }
            }
        }
    }

    private function visit(string $key): void
    {
        $status = $this->visited[$key] ?? null;

        if ($status === 'visited') {
            return;
        }

        if ($status === 'visiting') {
            throw new CircularDependencyException("Circular dependency detected involving seeder key: '{$key}'");
        }

        $this->visited[$key] = 'visiting';

        $class = $this->seedersByKey[$key];
        /** @var PackageSeeder $class */
        $dependencies = $class::dependencies();

        foreach ($dependencies as $dep) {
            $resolvedKeys = $this->resolveDependencyToKeys($dep);
            
            foreach ($resolvedKeys as $reqKey) {
                // Мы обрабатываем только те зависимости, которые есть в реестре.
                // Если зависимости нет в реестре - кидаем ошибку (строгий режим)
                if (!isset($this->seedersByKey[$reqKey])) {
                    throw new MissingDependencyException(
                         "Seeder '{$key}' declares dependency '{$dep}' which resolves to '{$reqKey}', but it is not registered."
                    );
                }

                // Рекурсивный вызов (исключенные ключи сюда уже не попадут благодаря validateGraphIntegrity)
                $this->visit($reqKey);
            }
        }

        $this->visited[$key] = 'visited';
        $this->result[] = $class;
    }

    /**
     * Превращает строку зависимости (имя пакета или ключ сидера) в массив ключей сидеров.
     */
    private function resolveDependencyToKeys(string $dependency): array
    {
        // 1. Это пакет?
        if (isset($this->keysByPackage[$dependency])) {
            return $this->keysByPackage[$dependency];
        }

        // 2. Это конкретный ключ?
        // (Мы возвращаем его даже если его нет в seedersByKey, проверку существования делаем позже)
        return [$dependency];
    }
}