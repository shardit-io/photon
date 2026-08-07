<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOException;

final class TestingDatabaseScope
{
    /**
     * @var array{token:string,schema:string}|false|null
     */
    private static array|false|null $resolved = null;

    private static ?string $generatedToken = null;

    /**
     * @return array{token:string,schema:string}|null
     */
    public static function current(): ?array
    {
        if (self::$resolved !== null) {
            return self::$resolved === false ? null : self::$resolved;
        }

        if (! self::testingEnvironmentActive()) {
            self::$resolved = false;

            return null;
        }

        $scope = self::scopeFromToken(
            getenv('PHOTON_TEST_SCOPE_TOKEN')
                ?: ($_SERVER['LARAVEL_PARALLEL_TESTING_TOKEN'] ?? null)
                ?: (self::$generatedToken ??= bin2hex(random_bytes(8))),
        );

        if ($scope === null) {
            self::$resolved = false;

            return null;
        }

        self::persistEnvironment($scope);
        self::ensureSchemaExists($scope['schema']);
        self::$resolved = $scope;

        return $scope;
    }

    /**
     * @return array{search_path:string}
     */
    public static function pgsqlConnectionOverrides(): array
    {
        $scope = self::current();

        if ($scope === null) {
            return ['search_path' => 'public'];
        }

        return ['search_path' => $scope['schema']];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function subprocessEnvironment(array $overrides = []): array
    {
        $env = [];

        foreach ([
            'DB_CONNECTION',
            'DB_HOST',
            'DB_PORT',
            'DB_DATABASE',
            'DB_USERNAME',
            'DB_PASSWORD',
            'TEST_DB_DATABASE',
        ] as $key) {
            $value = getenv($key);

            if ($value !== false) {
                $env[$key] = $value;
            }
        }

        $scope = self::scopeFromToken($overrides['PHOTON_TEST_SCOPE_TOKEN'] ?? self::current()['token'] ?? null);

        if ($scope !== null) {
            $env['PHOTON_TEST_SCOPE_TOKEN'] = $scope['token'];
            $env['DB_SCHEMA'] = $scope['schema'];
            $env['TEST_DB_SCHEMA'] = $scope['schema'];
        }

        return ['APP_ENV' => 'testing', ...$env, ...$overrides];
    }

    /**
     * @return array{token:string,schema:string}|null
     */
    private static function scopeFromToken(?string $token): ?array
    {
        $normalized = trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower((string) $token)), '_');

        if ($normalized === '') {
            return null;
        }

        $schema = rtrim(substr('photon_test_'.$normalized, 0, 63), '_');

        if ($schema === '') {
            return null;
        }

        return [
            'token' => $normalized,
            'schema' => $schema,
        ];
    }

    private static function testingEnvironmentActive(): bool
    {
        if (getenv('APP_ENV') === 'testing') {
            return true;
        }

        $argv = $_SERVER['argv'] ?? [];
        $script = basename((string) ($argv[0] ?? ''));
        $command = $argv[1] ?? null;

        if ($script === 'artisan' && $command === 'test') {
            return true;
        }

        return in_array($script, ['phpunit', 'pest'], true);
    }

    /**
     * @param  array{token:string,schema:string}  $scope
     */
    private static function persistEnvironment(array $scope): void
    {
        foreach ([
            'PHOTON_TEST_SCOPE_TOKEN' => $scope['token'],
            'DB_SCHEMA' => $scope['schema'],
            'TEST_DB_SCHEMA' => $scope['schema'],
        ] as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    private static function ensureSchemaExists(string $schema): void
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) getenv('DB_HOST'),
            (string) getenv('DB_PORT'),
            (string) getenv('DB_DATABASE'),
        );

        try {
            $pdo = new PDO(
                $dsn,
                (string) getenv('DB_USERNAME'),
                (string) getenv('DB_PASSWORD'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $pdo->exec(sprintf('CREATE SCHEMA IF NOT EXISTS "%s"', str_replace('"', '""', $schema)));
        } catch (PDOException) {
            // Let the real Laravel connection bootstrap report ordinary
            // database failures. This helper only prepares an isolated schema.
        }
    }
}
