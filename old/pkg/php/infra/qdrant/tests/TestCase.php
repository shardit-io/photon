<?php

namespace Tests;

use Init\Qdrant\RootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $app['config']->set('services.qdrant.url', 'http://qdrant:6333');
        $app['config']->set('services.qdrant.prefix', 'test_');
    }

    protected function getPackageProviders($app): array
    {
        return [
            LaravelDataServiceProvider::class,
            RootServiceProvider::class,
        ];
    }
}
