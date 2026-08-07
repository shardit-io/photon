<?php

namespace Init\Locations;

use Init\Locations\Commands\SyncCountryOsmLocationsCommand;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Locations\Filament\LocationsPlugin;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('locations')
            ->hasConfigFile()
            ->hasMigration('create_locations_tables')
            ->hasCommand(SyncCountryOsmLocationsCommand::class);
    }

    public function packageRegistered(): void
    {
        FilamentPluginRegistry::registerPlugin(LocationsPlugin::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
