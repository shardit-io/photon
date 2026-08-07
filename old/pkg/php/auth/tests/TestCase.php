<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\Facades\Artisan;
use Init\Auth\RootServiceProvider;
use Init\Core\FeatureManager\FeatureManagerMiddleware;
use Laravel\Socialite\SocialiteServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\Permission\PermissionServiceProvider;
use Tests\Support\TestFeatureManager;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', env('APP_KEY'));
        $app['config']->set('database.default', env('DB_CONNECTION', 'pgsql'));
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => env('DB_HOST', 'postgres'),
            'port' => (int) env('DB_PORT', 5432),
            'database' => env('DB_DATABASE', 'auth_test'),
            'username' => env('DB_USERNAME', 'auth'),
            'password' => env('DB_PASSWORD', 'auth'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.maintenance.driver', 'file');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.mailers.array', ['transport' => 'array']);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('auth.google.client_id', env('GOOGLE_CLIENT_ID', 'test-google-client-id'));
        $app['config']->set('auth.google.client_secret', env('GOOGLE_CLIENT_SECRET', 'test-google-client-secret'));
        $app['config']->set('auth.google.redirect', env('GOOGLE_REDIRECT_URI', '/api/auth/v1/google/callback'));
        $app['config']->set('auth.defaults.guard', 'sanctum');
        $app['config']->set('auth.guards.web', [
            'driver' => 'session',
            'provider' => 'users',
        ]);
        $app['config']->set('auth.providers.users', [
            'driver' => 'eloquent',
            'model' => \Init\Auth\Models\User::class,
        ]);
        $app['config']->set('auth.passwords.users', [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ]);

        $app->instance('auth.feature_manager', new TestFeatureManager());

        AliasLoader::getInstance()->alias('FeatureAllowed', FeatureManagerMiddleware::class);
        $app['router']->aliasMiddleware('feature.allowed', FeatureManagerMiddleware::class);
    }

    protected function getPackageProviders($app): array
    {
        return [
            SocialiteServiceProvider::class,
            SanctumServiceProvider::class,
            LaravelDataServiceProvider::class,
            PermissionServiceProvider::class,
            RootServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        TestFeatureManager::reset();

        $this->artisan('config:clear');
        $this->artisan('cache:clear');
    }

    protected function defineDatabaseMigrations(): void
    {
        Artisan::call('migrate:fresh');
        $this->app[Kernel::class]->setArtisan(null);
    }
}
