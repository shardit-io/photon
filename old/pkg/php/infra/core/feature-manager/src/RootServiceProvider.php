<?php

namespace Init\Core\FeatureManager;

use Illuminate\Support\ServiceProvider;
use Illuminate\Routing\Router;
use Illuminate\Contracts\Http\Kernel as KernelContract; 
// use Illuminate\Foundation\Http\Kernel as ConcreteKernel;

class RootServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $router = $this->app[Router::class];
        $router->aliasMiddleware('feature.allowed', FeatureManagerMiddleware::class);
    }

    protected function configureMiddlewarePriority(): void
    {
        $kernel = $this->app->make(KernelContract::class);

        if (method_exists($kernel, 'prependToMiddlewarePriority')) {
            $kernel->prependToMiddlewarePriority(FeatureManagerMiddleware::class);
        }
    }
}
