<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark;

use Init\Photon\VersionedState\Telemetry\HistogramSnapshot;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;

/**
 * Runs a sequence of BenchmarkScenarios, draining the InMemoryExporter
 * before the run so the resulting HistogramSnapshot reflects only the
 * benchmark workload (not bootstrapping noise from earlier requests).
 */
final class BenchmarkRunner
{
    /**
     * @param  iterable<BenchmarkScenario>  $scenarios
     */
    public function __construct(
        private iterable $scenarios,
        private InMemoryExporter $exporter,
    ) {}

    /**
     * @return array{snapshot: HistogramSnapshot, ran: list<string>, errors: list<array{id:string,message:string}>}
     */
    public function run(): array
    {
        $this->exporter->reset();

        $ran = [];
        $errors = [];

        foreach ($this->scenarios as $scenario) {
            $id = $scenario->id();
            try {
                $scenario->run();
                $ran[] = $id;
            } catch (\Throwable $e) {
                $errors[] = ['id' => $id, 'message' => $e->getMessage()];
            }
        }

        return [
            'snapshot' => HistogramSnapshot::fromInMemoryExporter($this->exporter),
            'ran' => $ran,
            'errors' => $errors,
        ];
    }
}
