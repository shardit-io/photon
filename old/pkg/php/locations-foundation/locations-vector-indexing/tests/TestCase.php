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
            'database' => env('DB_DATABASE', 'locations_vector_indexing_test'),
            'username' => env('DB_USERNAME', 'locations_vector_indexing'),
            'password' => env('DB_PASSWORD', 'locations_vector_indexing'),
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
            \Init\Locations\RootServiceProvider::class,
            \Init\Qdrant\RootServiceProvider::class,
            \Init\VectorIndexing\RootServiceProvider::class,
            \Init\LocationsVectorIndexing\RootServiceProvider::class,
        ];
    }
}
