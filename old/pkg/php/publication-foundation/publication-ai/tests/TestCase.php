<?php

namespace Tests;

use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('database.default', env('DB_CONNECTION', 'pgsql'));
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', 'postgres'),
            'port' => (int) env('DB_PORT', 5432),
            'database' => env('DB_DATABASE', 'publication_ai_test'),
            'username' => env('DB_USERNAME', 'publication_ai'),
            'password' => env('DB_PASSWORD', 'publication_ai'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');
    }

    protected function getPackageProviders($app): array
    {
        return [
            \Init\Core\Support\RootServiceProvider::class,
            \Init\Core\Filament\RootServiceProvider::class,
            \Init\Core\Database\RootServiceProvider::class,
            \Init\Spatie\MediaLibrary\RootServiceProvider::class,
            \Init\Comment\RootServiceProvider::class,
            \Init\Core\FeatureManager\RootServiceProvider::class,
            \Init\VisitorSession\RootServiceProvider::class,
            \Init\Reaction\RootServiceProvider::class,
            \Init\Taxonomy\RootServiceProvider::class,
            \Init\View\RootServiceProvider::class,
            \Init\Publication\RootServiceProvider::class,
            \Init\Filament\Extensions\RootServiceProvider::class,
            \Init\PublicationAi\RootServiceProvider::class,
        ];
    }
}
