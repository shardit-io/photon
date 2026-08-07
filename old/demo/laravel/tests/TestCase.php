<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $this->clearTestingBootstrapCaches();

        /** @var Application $app */
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $testConnection = 'pgsql';
        $testHost = env('TEST_DB_HOST', 'postgres_test');
        $testPort = env('TEST_DB_PORT', '5432');
        $testDatabase = env('TEST_DB_DATABASE', 'laravel_test_db');
        $testUsername = env('TEST_DB_USERNAME', 'project_user');
        $testPassword = env('TEST_DB_PASSWORD', 'secret');

        putenv("DB_CONNECTION={$testConnection}");
        putenv("DB_HOST={$testHost}");
        putenv("DB_PORT={$testPort}");
        putenv("DB_DATABASE={$testDatabase}");
        putenv("DB_USERNAME={$testUsername}");
        putenv("DB_PASSWORD={$testPassword}");

        $_ENV['DB_CONNECTION'] = $testConnection;
        $_ENV['DB_HOST'] = $testHost;
        $_ENV['DB_PORT'] = $testPort;
        $_ENV['DB_DATABASE'] = $testDatabase;
        $_ENV['DB_USERNAME'] = $testUsername;
        $_ENV['DB_PASSWORD'] = $testPassword;

        $_SERVER['DB_CONNECTION'] = $testConnection;
        $_SERVER['DB_HOST'] = $testHost;
        $_SERVER['DB_PORT'] = $testPort;
        $_SERVER['DB_DATABASE'] = $testDatabase;
        $_SERVER['DB_USERNAME'] = $testUsername;
        $_SERVER['DB_PASSWORD'] = $testPassword;

        $app['config']->set('database.default', 'pgsql');
        $app['config']->set('database.connections.pgsql.url', null);
        $app['config']->set('database.connections.pgsql.host', $testHost);
        $app['config']->set('database.connections.pgsql.port', $testPort);
        $app['config']->set('database.connections.pgsql.database', $testDatabase);
        $app['config']->set('database.connections.pgsql.username', $testUsername);
        $app['config']->set('database.connections.pgsql.password', $testPassword);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('translatable.use_fallback', true);



        DB::disconnect($testConnection);
        DB::purge($testConnection);
        DB::setDefaultConnection($testConnection);

        return $app;
    }

    protected function clearTestingBootstrapCaches(): void
    {
        $base = realpath(__DIR__.'/..');
        if ($base) {
            foreach ([
                'bootstrap/cache/config.php',
                'bootstrap/cache/events.php',
                'bootstrap/cache/packages.php',
                'bootstrap/cache/routes.php',
                'bootstrap/cache/services.php',
                'bootstrap/cache/testing-config.php',
                'bootstrap/cache/testing-events.php',
                'bootstrap/cache/testing-packages.php',
                'bootstrap/cache/testing-routes.php',
                'bootstrap/cache/testing-services.php',
            ] as $relativePath) {
                $path = $base.'/'.$relativePath;

                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }
}
