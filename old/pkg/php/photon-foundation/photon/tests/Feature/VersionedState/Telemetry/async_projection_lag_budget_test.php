<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Init\Photon\VersionedState\Benchmark\Scenarios\ProjectionLagBenchmarkProjector;
use Init\Photon\VersionedState\Benchmark\Scenarios\ProjectionLagScenario;
use Init\Photon\VersionedState\Telemetry\BudgetEntry;
use Init\Photon\VersionedState\Telemetry\BudgetGate;
use Init\Photon\VersionedState\Telemetry\HistogramSnapshot;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Tracer;

beforeEach(function (): void {
    $exporter = new InMemoryExporter;
    $this->app->instance(InMemoryExporter::class, $exporter);
    $this->app->instance(Metrics::class, $exporter);
    $this->app->instance(Tracer::class, $exporter);
});

it('treats missing projection lag samples as a required-budget failure', function (): void {
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => array_fill(0, 80, 0.005),
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.002),
    ]);

    $lag = collect(BudgetGate::defaults()->evaluate($snapshot)->entries())
        ->firstWhere('metric', MetricNames::PROJECTION_LAG);

    expect($lag->status)->toBe(BudgetEntry::STATUS_INSUFFICIENT_SAMPLES)
        ->and($lag->reason)->toBe('histogram_not_recorded');
});

it('records projection lag samples in the benchmark scenario', function (): void {
    config(['photon.versioned_state.perf_budget.iterations' => 60]);

    app(ProjectionLagScenario::class)->run();

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    expect($exporter->histogramValues(MetricNames::PROJECTION_LAG, ['projector' => ProjectionLagBenchmarkProjector::class]))
        ->toHaveCount(60);
});

it('passes the perf budget command when projection lag samples are present and below threshold', function (): void {
    /** @var Metrics $metrics */
    $metrics = app(Metrics::class);

    for ($i = 0; $i < 80; $i++) {
        $metrics->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
        $metrics->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        $metrics->histogram(MetricNames::PROJECTION_LAG, 0.150, ['projector' => 'search']);
    }

    $exit = Artisan::call('photon:perf:budget', [
        '--skip-benchmark' => true,
        '--json' => true,
    ]);

    $payload = json_decode(substr(Artisan::output(), (int) strpos(Artisan::output(), '{')), true);
    $lag = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::PROJECTION_LAG);

    expect($exit)->toBe(0)
        ->and($lag['status'])->toBe('passed');
});
