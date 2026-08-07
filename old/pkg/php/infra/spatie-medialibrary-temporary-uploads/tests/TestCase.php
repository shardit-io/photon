<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Init\Spatie\MediaLibrary\Madia;
use Init\Spatie\MediaLibrary\RootServiceProvider as SpatieMediaLibraryRootServiceProvider;
use Init\Spatie\MediaLibrary\TemporaryUploads\RootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
    }

    protected function getPackageProviders($app): array
    {
        return [
            LaravelDataServiceProvider::class,
            MediaLibraryServiceProvider::class,
            SpatieMediaLibraryRootServiceProvider::class,
            RootServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('app.maintenance.driver', 'file');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('filesystems.default', 'public');
        $app['config']->set('filesystems.disks.public', [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => 'http://localhost/storage',
            'visibility' => 'public',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('media-library.disk_name', 'public');
        $app['config']->set('media-library.media_model', Madia::class);
        $app['config']->set('spatie-medialibrary-temporary-uploads.middleware', []);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->artisan('migrate', ['--database' => 'testing'])->run();
        $this->app[Kernel::class]->setArtisan(null);
    }
}
