<?php

namespace Init\Core\Database;

class SeederRegistry
{
    private const DEFAULT_KEY = '__default';

    /** @var array<string, SeederRepository> */
    private static array $repositories = [];

    /**
     * Получить инстанс репозитория по ключу.
     */
    public static function instance(?string $key = null): SeederRepository
    {
        $key ??= self::DEFAULT_KEY;

        if (!isset(self::$repositories[$key])) {
            self::$repositories[$key] = new SeederRepository();
        }

        return self::$repositories[$key];
    }

    /**
     * Регистрация сидеров пакета.
     *
     * @param string $packageName Уникальное имя пакета
     * @param array<class-string<PackageSeeder>> $seederClasses
     * @param string|null $key Ключ коллекции сидеров (по умолчанию '__default')
     */
    public static function register(string $packageName, array $seederClasses, ?string $key = null): void
    {
        self::instance($key)->register($packageName, $seederClasses);
    }

    /**
     * Регистрация сидеров пакета, если пакет еще не зарегистрирован.
     *
     * @param string $packageName Уникальное имя пакета
     * @param array<class-string<PackageSeeder>> $seederClasses
     * @param string|null $key Ключ коллекции сидеров (по умолчанию '__default')
     */
    public static function registerIfNotExists(string $packageName, array $seederClasses, ?string $key = null): void
    {
        if (self::instance($key)->hasPackage($packageName)) {
            return;
        }

        self::register($packageName, $seederClasses, $key);
    }

    /**
     * Создает билдер для получения списка сидеров.
     *
     * @param string|null $key Ключ коллекции сидеров
     */
    public static function builder(?string $key = null): SeederGraphBuilder
    {
        return self::instance($key)->builder();
    }

    /**
     * Очищает все репозитории.
     */
    public static function flush(): void
    {
        self::$repositories = [];
    }
}
