<?php

namespace Init\Qdrant;

use Illuminate\Support\ServiceProvider;
use Init\Qdrant\Client\Qdrant;

class RootServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Qdrant::class, function ($app): Qdrant {
            return new Qdrant(
                url: $app['config']->get('services.qdrant.url'),
                prefix: $app['config']->get('services.qdrant.prefix'),
            );
        });
    }
}
