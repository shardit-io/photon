<?php

namespace Init\Photon\DemoKit;

use Init\Photon\Registry\PhotonIntegrationRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('photon-demo-kit');
    }

    public function packageRegistered(): void
    {
        $this->app->make(PhotonIntegrationRegistry::class)
            ->register($this->app->make(DemoPhotonIntegration::class));
    }
}
