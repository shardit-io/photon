<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Support\ServiceProvider;
use Init\Photon\CodeGeneration\Aggregates\AggregateGenerator;
use Init\Photon\CodeGeneration\Aggregates\GeneratedAggregateRegistryEditor;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterGenerator;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterProviderEditor;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterTargetResolver;
use Init\Photon\Commands\MakeAggregateCommand;
use Init\Photon\Commands\MakeLegacyImporterCommand;

/**
 * Artisan code generators: `make:photon-aggregate` and
 * `make:photon-legacy-importer`, plus the editors / resolvers they rely on.
 */
class CodeGenerationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->commands([
            MakeAggregateCommand::class,
            MakeLegacyImporterCommand::class,
        ]);

        $this->app->singleton(GeneratedAggregateRegistryEditor::class);
        $this->app->singleton(AggregateGenerator::class, function ($app) {
            return new AggregateGenerator(
                packageRoot: dirname(__DIR__, 2),
                registryEditor: $app->make(GeneratedAggregateRegistryEditor::class),
            );
        });
        $this->app->singleton(LegacyImporterProviderEditor::class);
        $this->app->singleton(LegacyImporterGenerator::class, function ($app) {
            return new LegacyImporterGenerator(
                frameworkRoot: dirname(__DIR__, 2),
                providerEditor: $app->make(LegacyImporterProviderEditor::class),
            );
        });
        $this->app->singleton(LegacyImporterTargetResolver::class);
    }
}
