<?php

namespace Init\Reaction;

use Init\Reaction\Services\ReactionManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('reaction')
            ->hasConfigFile()
            ->hasMigration('0001_01_01_000000_create_reactions_table');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(ReactionManager::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
