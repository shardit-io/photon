<?php

namespace Init\Core\Filament;

use Filament\PanelProvider;
use Init\Core\Support\Assert;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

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
            ->name('init-core-filament')
            ->hasConfigFile('core-filament')
            ->hasMigration('create_init_core_filament_table');
    }

    public function packageRegistered(): void
    {
        if (config('core-filament.use_default_panel_provider')) {
            $this->app->register(AdminPanelProvider::class);
        }
    }
}
