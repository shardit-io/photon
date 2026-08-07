<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\ServiceProvider;
use Init\Core\Filament\FilamentPluginRegistry;
use Init\Photon\Filament\RootPlugin as PhotonFilamentRootPlugin;
use Init\Photon\Filament\TimeTravel\AsOfToggle;

/**
 * Filament-side composition root for photon: registers the photon root
 * Filament plugin and exposes Filament-only helpers (time-travel toggle).
 *
 * Note: the package-level `Init\Photon\Filament\FilamentServiceProvider`
 * is a separate Spatie PackageServiceProvider responsible for the
 * `photon-filament` config file. This provider is the composition-root
 * hook bound from `RootServiceProvider`.
 */
class FilamentBindingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AsOfToggle::class);
    }

    public function boot(): void
    {
        FilamentPluginRegistry::registerPlugin(PhotonFilamentRootPlugin::make());
    }
}
