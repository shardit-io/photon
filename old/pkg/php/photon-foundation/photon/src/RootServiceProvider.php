<?php

namespace Init\Photon;

use Init\Core\Database\SeederRegistry;
use Init\Photon\Database\Seeders\RootSeeder;
use Init\Photon\Providers\CodeGenerationServiceProvider;
use Init\Photon\Providers\FilamentBindingsServiceProvider;
use Init\Photon\Providers\PagesServiceProvider;
use Init\Photon\Providers\ProfileServiceProvider;
use Init\Photon\Providers\SagasServiceProvider;
use Init\Photon\Providers\SearchServiceProvider;
use Init\Photon\Providers\TelemetryServiceProvider;
use Init\Photon\Providers\VersionedStateServiceProvider;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

/**
 * Photon composition root.
 *
 * Owns the Spatie package shell (config file + migrations) and delegates
 * all real bindings to focused bounded-context providers under
 * {@see \Init\Photon\Providers}. Keep this file *thin*: anything that
 * looks like a service registration, projector wiring, event-type call,
 * Filament plugin hookup, or HTTP route group belongs in a child provider.
 */
class RootServiceProvider extends PackageServiceProvider
{
    /**
     * Bounded-context providers this composition root delegates to.
     * Order matters only where one provider's `boot()` reads a binding
     * registered by another; cross-provider dependencies are resolved
     * lazily through the container, so this list is essentially
     * declarative.
     *
     * @var list<class-string>
     */
    private const CHILD_PROVIDERS = [
        TelemetryServiceProvider::class,
        VersionedStateServiceProvider::class,
        SagasServiceProvider::class,
        SearchServiceProvider::class,
        CodeGenerationServiceProvider::class,
        PagesServiceProvider::class,
        ProfileServiceProvider::class,
        FilamentBindingsServiceProvider::class,
    ];

    public function configurePackage(Package $package): void
    {
        $package
            ->name('photon')
            ->hasConfigFile()
            ->hasMigration('create_photon_workspace_values_table')
            ->hasMigration('create_photon_saga_starts_table');
    }

    public function packageRegistered(): void
    {
        $this->loadLocalizationManifest();
        $this->registerSeeders();

        foreach (self::CHILD_PROVIDERS as $provider) {
            $this->app->register($provider);
        }
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    private function loadLocalizationManifest(): void
    {
        $manifestPath = dirname(__DIR__).'/resources/photon-localization-manifest.json';
        $photonLocalizationManifest = is_file($manifestPath)
            ? json_decode((string) file_get_contents($manifestPath), true)
            : [];

        if (is_array($photonLocalizationManifest) && $photonLocalizationManifest !== []) {
            config()->set(
                'photon.localization_manifest',
                array_replace_recursive(
                    $photonLocalizationManifest,
                    (array) config('photon.localization_manifest', []),
                ),
            );
        }
    }

    private function registerSeeders(): void
    {
        SeederRegistry::registerIfNotExists('init/photon', [
            RootSeeder::class,
        ]);
    }
}
