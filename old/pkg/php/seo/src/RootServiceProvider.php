<?php

namespace Init\Seo;

use Illuminate\Support\Facades\Route;
use Init\Core\Database\SeederRegistry;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Seo\Database\Seeders\RootSeeder;
use Init\Seo\Filament\RootPlugin;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('seo')
            ->hasConfigFile()
            ->hasMigrations([
                '0001_01_01_001001_create_seo_meta_table',
                '0001_01_01_001002_create_seo_meta_resource_templates_table',
                '0001_01_01_001003_create_seo_meta_global_templates_table',
                '0001_01_01_001004_create_seo_pages_table',
                '0001_01_01_001005_add_scope_to_seo_meta_resource_templates_table',
            ]);
    }

    public function packageRegistered(): void
    {
        FilamentPluginRegistry::registerPlugin(RootPlugin::make());

        SeederRegistry::registerIfNotExists('init/seo', [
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
