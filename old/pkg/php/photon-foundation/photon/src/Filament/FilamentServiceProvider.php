<?php

declare(strict_types=1);

namespace Init\Photon\Filament;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('photon-filament')
            ->hasConfigFile('photon-filament');
    }
}
