<?php

namespace Init\SeoPhoton;

use Init\SeoPhoton\PageRuntime\SeoPhotonRuntimeDataProvider;
use Init\SeoPhoton\PageSettings\SeoPhotonPageSettingsExtension;
use Init\Photon\Pages\Registry\PhotonPageRuntimeDataRegistry;
use Init\Photon\Pages\Registry\PhotonPageSettingsExtensionRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('seo-photon');
    }

    public function packageBooted(): void
    {
        $this->app->make(PhotonPageSettingsExtensionRegistry::class)
            ->register($this->app->make(SeoPhotonPageSettingsExtension::class));

        $this->app->make(PhotonPageRuntimeDataRegistry::class)
            ->register($this->app->make(SeoPhotonRuntimeDataProvider::class));
    }
}
