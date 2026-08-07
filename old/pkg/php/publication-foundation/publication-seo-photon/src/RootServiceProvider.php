<?php

namespace Init\PublicationSeoPhoton;

use Init\PublicationSeoPhoton\PageRuntime\PublicationSeoPhotonRuntimeDataProvider;
use Init\PublicationSeoPhoton\PageSettings\PublicationSeoPhotonPageSettingsExtension;
use Init\Photon\Pages\Registry\PhotonPageRuntimeDataRegistry;
use Init\Photon\Pages\Registry\PhotonPageSettingsExtensionRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('publication-seo-photon');
    }

    public function packageBooted(): void
    {
        $this->app->make(PhotonPageSettingsExtensionRegistry::class)
            ->register($this->app->make(PublicationSeoPhotonPageSettingsExtension::class));

        $this->app->make(PhotonPageRuntimeDataRegistry::class)
            ->register($this->app->make(PublicationSeoPhotonRuntimeDataProvider::class));
    }
}
