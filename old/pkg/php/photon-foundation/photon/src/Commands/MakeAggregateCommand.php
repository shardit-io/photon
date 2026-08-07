<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Init\Photon\CodeGeneration\Aggregates\AggregateGenerator;
use Init\Photon\CodeGeneration\Aggregates\AggregateGenerationOptions;
use RuntimeException;

final class MakeAggregateCommand extends Command
{
    protected $signature = 'photon:make:aggregate
        {name : StudlyCase aggregate name}
        {--tests : Emit package tests}
        {--upcaster : Emit an upcaster scaffold and manifest metadata}
        {--saga : Emit a Temporal saga scaffold and manifest metadata}';

    protected $description = 'Generate a Photon aggregate scaffold inside the shared package.';

    public function __construct(private readonly AggregateGenerator $generator)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $options = new AggregateGenerationOptions(
            withTests: (bool) $this->option('tests'),
            withUpcaster: (bool) $this->option('upcaster'),
            withSaga: (bool) $this->option('saga'),
        );

        try {
            $plan = $this->generator->plan((string) $this->argument('name'), $options);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($plan->collisions !== []) {
            $this->error('Generation blocked by existing files:');

            foreach ($plan->collisions as $path) {
                $this->line(' - ' . $path);
            }

            $this->line('No files were written.');

            return self::FAILURE;
        }

        $plan = $this->generator->write($plan);

        $this->info(sprintf('Generated Photon aggregate [%s].', $plan->aggregate));

        foreach (array_keys($plan->writes) as $path) {
            $this->line(' - ' . $path);
        }

        $this->line(' - ' . $plan->registryPath);

        return self::SUCCESS;
    }
}
