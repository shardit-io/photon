<?php

namespace Init\VisitorSession;

use Init\VisitorSession\Support\RequestActorResolver;
use Init\VisitorSession\Support\VisitorSessionManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('visitor-session')
            ->hasConfigFile()
            ->hasMigration('0001_01_01_000000_create_visitor_sessions_table');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(VisitorSessionManager::class);
        $this->app->singleton(RequestActorResolver::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
