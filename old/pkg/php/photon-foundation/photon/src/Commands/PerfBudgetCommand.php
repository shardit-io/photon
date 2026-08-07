<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Container\Container;
use Init\Photon\VersionedState\Telemetry\BudgetArtifactStore;
use Init\Photon\VersionedState\Benchmark\BenchmarkRunner;
use Init\Photon\VersionedState\Benchmark\BenchmarkScenario;
use Init\Photon\VersionedState\Telemetry\BudgetEntry;
use Init\Photon\VersionedState\Telemetry\BudgetGate;
use Init\Photon\VersionedState\Telemetry\HistogramSnapshot;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\Tracer;

/**
 * Run the versioned-state benchmark suite and enforce the merge-blocker
 * performance budgets. See docs/runbook/performance-budget.md.
 */
final class PerfBudgetCommand extends Command
{
    protected $signature = 'photon:perf:budget
        {--waiver= : Reason for accepting a known regression. Logs the breach but exits 0. Format: "TICKET reason".}
        {--json : Emit structured BudgetResult JSON instead of the human table.}
        {--skip-benchmark : Evaluate the gate against an already-populated InMemoryExporter (used by tests).}';

    protected $description = 'Run versioned-state benchmark suite and enforce performance budgets (merge gate).';

    public function handle(BudgetGate $gate, BudgetArtifactStore $artifacts): int
    {
        $this->bindInMemoryExporter();

        $skipBench = (bool) $this->option('skip-benchmark');
        $errors = [];
        $ranIds = [];

        if (! $skipBench) {
            /** @var BenchmarkRunner $runner */
            $runner = Container::getInstance()->make(BenchmarkRunner::class);
            $outcome = $runner->run();
            $errors = $outcome['errors'];
            $ranIds = $outcome['ran'];
            $snapshot = $outcome['snapshot'];
        } else {
            /** @var InMemoryExporter $exporter */
            $exporter = Container::getInstance()->make(InMemoryExporter::class);
            $snapshot = HistogramSnapshot::fromInMemoryExporter($exporter);
        }

        $result = $gate->evaluate($snapshot);
        $waiver = $this->option('waiver');
        $waiverString = is_string($waiver) ? trim($waiver) : '';
        $hasWaiver = $waiverString !== '';

        $jsonMode = (bool) $this->option('json');

        $payload = [
            'generatedAt' => now('UTC')->toAtomString(),
            'ranScenarios' => $ranIds,
            'scenarioErrors' => $errors,
            'budget' => $result->toArray(),
            'waiver' => $hasWaiver ? $waiverString : null,
        ];

        $artifacts->write($payload);

        if ($jsonMode) {
            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->renderTable($result, $errors, $ranIds, $hasWaiver ? $waiverString : null);
        }

        if ($errors !== []) {
            return self::FAILURE;
        }

        if ($result->overallPassed()) {
            return self::SUCCESS;
        }

        if ($hasWaiver) {
            if (! $jsonMode) {
                $this->warn(sprintf('WAIVER ACCEPTED: %s', $waiverString));
                $this->warn('Failed budgets are recorded in the JSON output and CI artifact.');
            }
            return self::SUCCESS;
        }

        if (! $jsonMode) {
            $this->error('Performance budget breached. See docs/runbook/performance-budget.md for the waiver procedure.');
        }
        return self::FAILURE;
    }

    private function bindInMemoryExporter(): void
    {
        $container = Container::getInstance();
        $exporter = $container->make(InMemoryExporter::class);
        $container->instance(Tracer::class, $exporter);
        $container->instance(Metrics::class, $exporter);
        // Force re-resolution of services that captured the previous Tracer/Metrics.
        foreach ([
            'Init\\Photon\\VersionedState\\EventStore',
            'Init\\Photon\\VersionedState\\CommandBus',
            BenchmarkRunner::class,
        ] as $abstract) {
            if ($container->resolved($abstract)) {
                $container->forgetInstance($abstract);
            }
        }
    }

    /**
     * @param  list<array{id:string,message:string}>  $errors
     * @param  list<string>  $ranIds
     */
    private function renderTable(\Init\Photon\VersionedState\Telemetry\BudgetResult $result, array $errors, array $ranIds, ?string $waiver): void
    {
        $this->info(sprintf('photon:perf:budget — scenarios run: %d', count($ranIds)));
        if ($ranIds !== []) {
            $this->line('  ' . implode(', ', $ranIds));
        }
        $rows = [];
        foreach ($result->entries() as $entry) {
            $rows[] = [
                $entry->metric,
                $entry->percentile,
                $entry->observedSeconds === null ? '—' : sprintf('%.4fs', $entry->observedSeconds),
                sprintf('%.4fs', $entry->thresholdSeconds),
                $entry->sampleCount,
                $entry->status . ($entry->reason !== null ? " ({$entry->reason})" : ''),
            ];
        }
        $this->table(['metric', 'pctile', 'observed', 'threshold', 'samples', 'status'], $rows);

        foreach ($errors as $err) {
            $this->error(sprintf('scenario %s threw: %s', $err['id'], $err['message']));
        }
        if ($waiver !== null) {
            $this->warn(sprintf('waiver supplied: %s', $waiver));
        }
        if ($result->overallPassed() && $errors === [] && $waiver === null) {
            $this->info('All budgets passed.');
        }
    }
}
