<?php

namespace Init\Taxonomy;

use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Init\Taxonomy\Commands\FixTreeCommand;
use Init\Taxonomy\Database\Seeders\RootSeeder;
use Init\Taxonomy\Filament\TaxonomyPlugin;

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
            ->name('taxonomy')
            ->hasConfigFile()
            ->hasMigration('create_taxonomy_table')
            ->hasCommand(FixTreeCommand::class);
    }

    public function packageRegistered(): void
    {
        FilamentPluginRegistry::registerPlugin(TaxonomyPlugin::make());

        SeederRegistry::registerIfNotExists('init/taxonomy', [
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
