<?php

namespace Init\PublicationAi;

use Init\Core\Filament\FilamentPluginRegistry;
use Init\Publication\Ext\PublicationFilamentExtRegistry;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Filament\RootPlugin;
use Init\PublicationAi\Filament\Resources\Publications\Components\PublicationAiPlateEntry;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('publication-ai')
            ->hasConfigFile()
            ->hasViews()
            ->hasMigrations([
                '0001_01_01_000000_create_publication_ai_generations_table',
                '0001_01_01_000001_create_publication_ai_generation_sections_table',
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(PublicationAiConfig::class);

        FilamentPluginRegistry::registerPlugin(RootPlugin::make());
        PublicationFilamentExtRegistry::registerFormComponent(PublicationAiPlateEntry::make());
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__ . "/../database/migrations");

        Publication::resolveRelationUsing('aiGenerations', function (Publication $publication) {
            return $publication->hasMany(PublicationAiGeneration::class, 'publication_id', 'id');
        });
    }
}
