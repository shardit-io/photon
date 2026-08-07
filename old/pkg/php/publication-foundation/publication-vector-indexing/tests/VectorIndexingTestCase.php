<?php

namespace Init\PublicationVectorIndexing\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class VectorIndexingTestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('app.locale', 'ru');
        $app['config']->set('app.fallback_locale', 'ru');
        $app['config']->set('translatable.locales', ['ru', 'en']);
        $app['config']->set('translatable.use_fallback', true);
        $driver = env('DB_CONNECTION', 'sqlite');
        $app['config']->set('database.default', $driver);
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => $this->sqliteDatabasePath(),
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', 'postgres'),
            'port' => (int) env('DB_PORT', 5432),
            'database' => env('DB_DATABASE', 'publication_vector_indexing_test'),
            'username' => env('DB_USERNAME', 'publication_vector_indexing'),
            'password' => env('DB_PASSWORD', 'publication_vector_indexing'),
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
            \Init\Photon\RootServiceProvider::class,
            \Init\Core\Database\RootServiceProvider::class,
            \Init\Core\Support\RootServiceProvider::class,
            \Init\Spatie\MediaLibrary\RootServiceProvider::class,
            \Init\Comment\RootServiceProvider::class,
            \Init\Core\FeatureManager\RootServiceProvider::class,
            \Init\Core\Filament\RootServiceProvider::class,
            \Init\VisitorSession\RootServiceProvider::class,
            \Init\Reaction\RootServiceProvider::class,
            \Init\Taxonomy\RootServiceProvider::class,
            \Init\View\RootServiceProvider::class,
            \Init\Publication\RootServiceProvider::class,
            \Init\Qdrant\RootServiceProvider::class,
            \Init\VectorIndexing\RootServiceProvider::class,
            \Init\PublicationVectorIndexing\RootServiceProvider::class,
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        if (config('database.default') === 'sqlite') {
            $databasePath = $this->sqliteDatabasePath();

            if (! is_dir(dirname($databasePath))) {
                mkdir(dirname($databasePath), 0777, true);
            }

            if (! file_exists($databasePath)) {
                touch($databasePath);
            }
        }

        Artisan::call('migrate:fresh', ['--database' => config('database.default'), '--force' => true]);
        Artisan::call('migrate', [
            '--database' => config('database.default'),
            '--realpath' => true,
            '--path' => dirname(__DIR__).'/database/migrations',
            '--force' => true,
        ]);
        $this->app[Kernel::class]->setArtisan(null);
    }

    protected function tearDown(): void
    {
        DB::disconnect((string) config('database.default'));
        DB::purge((string) config('database.default'));

        $databasePath = $this->sqliteDatabasePath();

        if (is_file($databasePath)) {
            unlink($databasePath);
        }

        parent::tearDown();
    }

    private function sqliteDatabasePath(): string
    {
        return dirname(__DIR__).'/database/testbench.sqlite';
    }
}
