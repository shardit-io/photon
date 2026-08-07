<?php

namespace SettingsTests;

use Init\Core\Database\RootServiceProvider as CoreDatabaseServiceProvider;
use Init\Core\Filament\RootServiceProvider as CoreFilamentServiceProvider;
use Init\Core\Support\RootServiceProvider as CoreSupportServiceProvider;
use Init\Settings\RootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('app.locale', 'ru');
        $app['config']->set('app.fallback_locale', 'ru');
        $app['config']->set('translatable.locales', ['ru', 'en']);
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('session.driver', 'array');
    }

    protected function getPackageProviders($app): array
    {
        return [
            CoreDatabaseServiceProvider::class,
            CoreFilamentServiceProvider::class,
            CoreSupportServiceProvider::class,
            RootServiceProvider::class,
        ];
    }
}
