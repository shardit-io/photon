<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterGenerationOptions;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterGenerator;
use Init\Photon\CodeGeneration\LegacyImporters\LegacyImporterTargetResolver;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use RuntimeException;

final class MakeLegacyImporterCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    protected $signature = 'photon:make:legacy-importer
        {name : StudlyCase importer name}
        {--tests : Emit package tests}
        {--package-root= : Owning Composer package root to write into.}
        {--provider= : Override the owning package service provider class to update.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Generate a reusable Photon legacy importer scaffold inside an owning Composer package.';

    public function __construct(
        private readonly LegacyImporterGenerator $generator,
        private readonly LegacyImporterTargetResolver $targets,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $json = (bool) $this->option('json');
        $options = new LegacyImporterGenerationOptions(
            withTests: (bool) $this->option('tests'),
            providerClass: is_string($this->option('provider')) && $this->option('provider') !== ''
                ? (string) $this->option('provider')
                : null,
        );

        try {
            $target = $this->targets->resolve($this->requiredPackageRoot(), $options->providerClass);
            $plan = $this->generator->plan((string) $this->argument('name'), $target, $options);
        } catch (RuntimeException $exception) {
            return $this->renderFailure($json, $exception->getMessage());
        }

        if ($plan->collisions !== []) {
            return $this->renderFailure(
                $json,
                'Generation blocked by existing files.',
                ['collisions' => $plan->collisions],
            );
        }

        try {
            $plan = $this->generator->write($plan);
        } catch (RuntimeException $exception) {
            return $this->renderFailure($json, $exception->getMessage());
        }

        $files = $plan->changedFiles();

        return $this->renderStructuredSuccess(
            [
                'status' => 'generated',
                'importer' => $plan->importer,
                'packageRoot' => $target->packageRoot,
                'provider' => $target->providerClass,
                'files' => $files,
            ],
            $json,
            function () use ($plan, $files, $target): void {
                $this->info(sprintf(
                    'Generated legacy importer [%s] in [%s].',
                    $plan->importer,
                    $target->packageName,
                ));

                foreach ($files as $path) {
                    $this->line(' - '.$path);
                }
            },
        );
    }

    private function requiredPackageRoot(): string
    {
        $packageRoot = $this->option('package-root');

        if (! is_string($packageRoot) || trim($packageRoot) === '') {
            throw new RuntimeException('Pass --package-root with the owning Composer package root.');
        }

        return $packageRoot;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderFailure(bool $json, string $message, array $payload = []): int
    {
        if ($json) {
            $this->line($this->prettyJson([
                'error' => $message,
                ...$payload,
            ]));
        } else {
            $this->error($message);

            foreach (($payload['collisions'] ?? []) as $path) {
                $this->line(' - '.$path);
            }
        }

        return self::FAILURE;
    }
}
