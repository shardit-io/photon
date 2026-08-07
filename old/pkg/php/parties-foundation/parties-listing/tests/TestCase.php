<?php

namespace Tests;

use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('app.locale', 'ru');
        $app['config']->set('app.fallback_locale', 'ru');
        $app['config']->set('app.maintenance.driver', 'file');
        $app['config']->set('translatable.locales', ['ru', 'en', 'kk']);
        $app['config']->set('translatable.use_fallback', true);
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
            \Astrotomic\Translatable\TranslatableServiceProvider::class,
            \Init\Core\Database\RootServiceProvider::class,
            \Init\Core\Support\RootServiceProvider::class,
            \Init\Core\Filament\RootServiceProvider::class,
            \Init\Parties\RootServiceProvider::class,
            \Init\Taxonomy\RootServiceProvider::class,
            \Init\Settings\RootServiceProvider::class,
            \Init\Parties\Listing\RootServiceProvider::class,
        ];
    }
}
