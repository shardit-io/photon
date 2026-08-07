<?php

namespace Init\View;

use Init\View\Services\ViewManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('view')
            ->hasConfigFile()
            ->hasMigration('0001_01_01_000000_create_views_table');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(ViewManager::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
