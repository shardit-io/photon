<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

use Illuminate\Support\Str;
use RuntimeException;

final class LegacyImporterGenerator
{
    public function __construct(
        private readonly string $frameworkRoot,
        private readonly LegacyImporterProviderEditor $providerEditor,
    ) {}

    public function plan(
        string $name,
        LegacyImporterPackageTarget $target,
        LegacyImporterGenerationOptions $options,
    ): GeneratedLegacyImporterPlan {
        $importer = trim($name);

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $importer)) {
            throw new RuntimeException('Legacy importer name must be StudlyCase and contain only letters and numbers.');
        }

        $pluralImporter = Str::pluralStudly($importer);
        $snakeImporter = Str::snake($importer);
        $snakePlural = Str::snake($pluralImporter);
        $kebabPlural = Str::of($pluralImporter)->snake('-')->toString();
        $namespace = rtrim($target->sourceNamespace, '\\').'\\Generated\\LegacyImporters\\'.$importer;
        $testNamespace = rtrim($target->testNamespace, '\\').'\\Feature\\Generated\\LegacyImporters\\'.$importer;
        $commandClass = 'ImportLegacy'.$pluralImporter.'Command';
        $commandClassName = $namespace.'\\'.$commandClass;
        $generatedRoot = $target->sourcePath.'/Generated/LegacyImporters/'.$importer;
        $testRoot = $target->testPath.'/Feature/Generated/LegacyImporters/'.$importer;

        $context = [
            'importer' => $importer,
            'plural_importer' => $pluralImporter,
            'snake_importer' => $snakeImporter,
            'snake_plural' => $snakePlural,
            'kebab_plural' => $kebabPlural,
            'namespace' => $namespace,
            'test_namespace' => $testNamespace,
            'command_class' => $commandClass,
            'command_signature' => $kebabPlural.':import-legacy',
            'operation_kind' => $snakeImporter.'.legacy_import',
            'legacy_source' => 'legacy.'.$snakePlural,
            'legacy_table' => 'legacy_'.$snakePlural,
            'csv_filename' => $snakePlural.'.csv',
            'package_name' => $target->packageName,
        ];

        $creates = [
            $generatedRoot.'/'.$commandClass.'.php' => $this->renderStub('Command.php.stub', $context),
        ];

        if ($options->withTests) {
            $creates[$testRoot.'/'.$commandClass.'Test.php'] = $this->renderStub('Test.php.stub', $context);
        }

        $collisions = [];

        foreach (array_keys($creates) as $path) {
            if (is_file($path)) {
                $collisions[] = $path;
            }
        }

        $updates = [
            $target->providerPath => $this->providerEditor->registerCommand(
                $target->providerPath,
                $commandClassName,
            ),
        ];

        return new GeneratedLegacyImporterPlan(
            importer: $importer,
            creates: $creates,
            updates: $updates,
            collisions: $collisions,
        );
    }

    public function write(GeneratedLegacyImporterPlan $plan): GeneratedLegacyImporterPlan
    {
        if ($plan->collisions !== []) {
            throw new RuntimeException('Generation blocked by file collisions.');
        }

        $written = [];
        $originalUpdates = [];

        try {
            foreach ($plan->creates as $path => $contents) {
                $directory = dirname($path);

                if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                    throw new RuntimeException(sprintf('Unable to create directory [%s].', $directory));
                }

                if (file_put_contents($path, $contents) === false) {
                    throw new RuntimeException(sprintf('Unable to write [%s].', $path));
                }

                $written[] = $path;
            }

            foreach ($plan->updates as $path => $contents) {
                $originalUpdates[$path] = is_file($path)
                    ? (string) file_get_contents($path)
                    : null;

                if (file_put_contents($path, $contents) === false) {
                    throw new RuntimeException(sprintf('Unable to update [%s].', $path));
                }
            }

            return $plan;
        } catch (\Throwable $exception) {
            foreach (array_reverse($written) as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            foreach ($originalUpdates as $path => $contents) {
                if ($contents !== null) {
                    file_put_contents($path, $contents);
                }
            }

            throw $exception;
        }
    }

    private function renderStub(string $stub, array $context): string
    {
        $stubPath = $this->frameworkRoot.'/resources/stubs/photon-make-legacy-importer/'.$stub;

        if (! is_file($stubPath)) {
            throw new RuntimeException(sprintf('Missing stub [%s].', $stubPath));
        }

        $contents = (string) file_get_contents($stubPath);

        return strtr($contents, [
            '{{ importer }}' => $context['importer'],
            '{{ plural_importer }}' => $context['plural_importer'],
            '{{ snake_importer }}' => $context['snake_importer'],
            '{{ snake_plural }}' => $context['snake_plural'],
            '{{ kebab_plural }}' => $context['kebab_plural'],
            '{{ namespace }}' => $context['namespace'],
            '{{ test_namespace }}' => $context['test_namespace'],
            '{{ command_class }}' => $context['command_class'],
            '{{ command_signature }}' => $context['command_signature'],
            '{{ operation_kind }}' => $context['operation_kind'],
            '{{ legacy_source }}' => $context['legacy_source'],
            '{{ legacy_table }}' => $context['legacy_table'],
            '{{ csv_filename }}' => $context['csv_filename'],
            '{{ package_name }}' => $context['package_name'],
        ]);
    }
}
