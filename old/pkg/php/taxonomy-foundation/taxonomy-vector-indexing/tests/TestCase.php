<?php

namespace Tests;

use Init\Qdrant\RootServiceProvider as QdrantRootServiceProvider;
use Init\TaxonomyVectorIndexing\RootServiceProvider;
use Init\VectorIndexing\RootServiceProvider as VectorIndexingRootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Tests\Support\TestMigrationsServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', env('APP_KEY'));
        $app['config']->set('app.locale', 'ru');
        $app['config']->set('app.fallback_locale', 'ru');
        $app['config']->set('translatable.locales', ['ru', 'en']);
        $app['config']->set('translatable.use_fallback', true);
        $app['config']->set('database.default', env('DB_CONNECTION', 'pgsql'));
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', 'postgres'),
            'port' => (int) env('DB_PORT', 5432),
            'database' => env('DB_DATABASE', 'taxonomy_vector_indexing_test'),
            'username' => env('DB_USERNAME', 'taxonomy'),
            'password' => env('DB_PASSWORD', 'taxonomy'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('services.qdrant.url', 'http://qdrant:6333');
        $app['config']->set('services.qdrant.prefix', 'test_');
        $app['config']->set('vector-indexing.sync.schedule', false);
        $app['config']->set('vector-indexing.sync.queue_connection', null);
        $app['config']->set('vector-indexing.sync.queue', null);
        $app['config']->set('vector-indexing.sync.embedding_chunk', 50);
        $app['config']->set('vector-indexing.qdrant.vector_name', 'content');
        $app['config']->set('vector-indexing.search.default_limit', 10);
    }

    protected function getPackageProviders($app): array
    {
        return [
            LaravelDataServiceProvider::class,
            QdrantRootServiceProvider::class,
            VectorIndexingRootServiceProvider::class,
            TestMigrationsServiceProvider::class,
            RootServiceProvider::class,
        ];
    }
}
