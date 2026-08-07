<?php

namespace Init\Settings;

use Init\Core\Filament\FilamentPluginRegistry;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Settings\Aggregates\Settings as SettingsAggregate;
use Init\Settings\Commands\CorrectSettingsEvent;
use Init\Settings\Commands\RestoreSettingsRevision;
use Init\Settings\Commands\SaveSettings;
use Init\Settings\Console\ImportLegacySettingsCommand;
use Init\Settings\Events\SettingsCorrected;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Events\SettingsSaved;
use Init\Settings\Events\SettingsStateRestored;
use Init\Settings\Filament\RootPlugin;
use Init\Settings\Handlers\CorrectSettingsEventHandler;
use Init\Settings\Handlers\RestoreSettingsRevisionHandler;
use Init\Settings\Handlers\SaveSettingsHandler;
use Init\Settings\Models\SettingsView;
use Init\Settings\Projectors\SettingsProjector;
use Init\Settings\Support\LocaleRegistry;
use Init\Settings\Support\SettingsEventQuery;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsProjectionSource;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Throwable;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('settings')
            ->hasConfigFile('settings')
            ->hasMigration('0001_01_01_000000_create_settings_locales_table')
            ->hasMigration('2026_05_15_000000_create_settings_views_table')
            ->hasCommand(ImportLegacySettingsCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(LocaleRegistry::class);
        $this->app->singleton(SettingsProjectionSource::class);
        $this->app->singleton(SettingsEventQuery::class);

        FilamentPluginRegistry::registerPlugin(RootPlugin::make());

        if (! class_exists(CommandBus::class)) {
            return;
        }

        $this->app->singleton(SettingsProjector::class);
        $this->app->singleton(SettingsMutationService::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->registerVersionedState();

        if ($this->app->runningUnitTests()) {
            return;
        }

        $this->app->booted(function (): void {
            try {
                $this->app->make(LocaleRegistry::class)->bootstrapApplicationState();
            } catch (Throwable) {
                // Defer to lazy registry bootstrap when the database is not ready yet.
            }
        });
    }

    private function registerVersionedState(): void
    {
        if (! class_exists(CommandBus::class)) {
            return;
        }

        $eventTypes = $this->app->make(EventTypeRegistry::class);
        $eventTypes->register(SettingsLegacyImported::class);
        $eventTypes->register(SettingsSaved::class);
        $eventTypes->register(SettingsCorrected::class);
        $eventTypes->register(SettingsStateRestored::class);

        $this->app->make(ProjectorRegistry::class)->register(
            $this->app->make(SettingsProjector::class),
        );
        $this->app->make(AsyncProjectorRegistry::class)->register(
            $this->app->make(SettingsProjector::class),
        );

        $this->app->make(AggregateRegistry::class)->register(
            SettingsAggregate::TYPE,
            SettingsAggregate::class,
        );

        $this->app->make(CommandBus::class)->register(SaveSettings::class, SaveSettingsHandler::class);
        $this->app->make(CommandBus::class)->register(CorrectSettingsEvent::class, CorrectSettingsEventHandler::class);
        $this->app->make(CommandBus::class)->register(RestoreSettingsRevision::class, RestoreSettingsRevisionHandler::class);

        $this->app->make(ProjectionModelRegistry::class)->register(
            SettingsAggregate::TYPE,
            SettingsView::class,
        );
    }
}
