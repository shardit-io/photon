<?php

namespace Init\Filament\Extensions;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-extensions')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigration('create_filament_extensions_table');
    }

    public function packageRegistered(): void {}

    public function packageBooted(): void {}
}
