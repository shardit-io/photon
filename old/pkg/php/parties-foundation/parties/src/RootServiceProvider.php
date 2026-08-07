<?php

namespace Init\Parties;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\AssetManager;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Init\Parties\Database\Seeders\RootSeeder;
use Init\Parties\Filament\RootPlugin;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('parties')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_parties_table');
    }

    public function packageRegistered(): void
    {
        $this->app->resolving(AssetManager::class, function (): void {
            FilamentAsset::register([
                AlpineComponent::make('yandex-map-point', __DIR__ . '/../resources/js/components/yandex-map-point.js'),
            ], 'init/parties');
        });

        FilamentPluginRegistry::registerPlugin(new RootPlugin());
        SeederRegistry::registerIfNotExists('init/parties', [
            RootSeeder::class,
        ]);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Route::prefix('api')
            ->middleware('api')
            ->group(__DIR__ . '/../routes/api.php');
    }
}
