<?php

namespace Init\PublicationPhoton;

use Init\Publication\Support\PublicationEntityRegistry;
use Init\PublicationPhoton\Pages\PublicationArchivePageDefinition;
use Init\PublicationPhoton\Pages\PublicationSinglePageDefinition;
use Init\Photon\Pages\Registry\PhotonPageRegistry;
use Init\Photon\Registry\PhotonIntegrationRegistry;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('publication-photon')
            ->hasConfigFile();
    }

    public function packageRegistered(): void
    {
        $manifest = config('publication-photon.localization_manifest', []);

        if (! is_array($manifest) || $manifest === []) {
            return;
        }

        config()->set(
            'photon.localization_manifest',
            array_replace_recursive((array) config('photon.localization_manifest', []), $manifest),
        );
    }

    public function packageBooted(): void
    {
        $this->app->make(PhotonIntegrationRegistry::class)
            ->register($this->app->make(PublicationPhotonIntegration::class));

        $pageRegistry = $this->app->make(PhotonPageRegistry::class);

        foreach (array_keys(PublicationEntityRegistry::all()) as $entityCode) {
            $pageRegistry->register(
                $this->app->makeWith(PublicationArchivePageDefinition::class, [
                    'entityCode' => $entityCode,
                ]),
            );

            $pageRegistry->register(
                $this->app->makeWith(PublicationSinglePageDefinition::class, [
                    'entityCode' => $entityCode,
                ]),
            );
        }
    }
}
