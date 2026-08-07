<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Benchmark\BenchmarkRunner;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Tracer;

beforeEach(function (): void {
    $exporter = new InMemoryExporter;
    $this->app->instance(InMemoryExporter::class, $exporter);
    $this->app->instance(Tracer::class, $exporter);
    $this->app->instance(Metrics::class, $exporter);
});

function seedHistograms(callable $populator): void
{
    /** @var Metrics $m */
    $m = app(Metrics::class);
    $populator($m);
}

function seedProjectionLagSamples(Metrics $metrics, int $count = 80, float $value = 0.100): void
{
    for ($i = 0; $i < $count; $i++) {
        $metrics->gauge(MetricNames::PROJECTION_LAG, $value, ['projector' => 'benchmark-'.$i]);
    }
}

it('exits 0 with a green table when all budgets pass (--skip-benchmark)', function (): void {
    seedHistograms(function (Metrics $m): void {
        for ($i = 0; $i < 80; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
            $m->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        }
        seedProjectionLagSamples($m);
    });

    $this->artisan('photon:perf:budget', ['--skip-benchmark' => true])
        ->expectsOutputToContain('All budgets passed.')
        ->assertExitCode(0);
});

it('exits non-zero on a write_latency breach without a waiver', function (): void {
    seedHistograms(function (Metrics $m): void {
        for ($i = 0; $i < 90; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 10; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.080, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 80; $i++) {
            $m->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        }
        seedProjectionLagSamples($m);
    });

    $this->artisan('photon:perf:budget', ['--skip-benchmark' => true])
        ->expectsOutputToContain('Performance budget breached')
        ->assertExitCode(1);
});

it('flips exit to 0 when a waiver is supplied (failed entry stays in JSON)', function (): void {
    seedHistograms(function (Metrics $m): void {
        for ($i = 0; $i < 90; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 10; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.080, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 80; $i++) {
            $m->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        }
        seedProjectionLagSamples($m);
    });

    $this->artisan('photon:perf:budget', [
        '--skip-benchmark' => true,
        '--waiver' => 'PHOTON-123 hot path refactor',
    ])
        ->expectsOutputToContain('WAIVER ACCEPTED: PHOTON-123 hot path refactor')
        ->assertExitCode(0);
});

it('emits parseable JSON via --json including failed entries even with a waiver', function (): void {
    seedHistograms(function (Metrics $m): void {
        for ($i = 0; $i < 90; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 10; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.080, ['outcome' => 'ok']);
        }
        for ($i = 0; $i < 80; $i++) {
            $m->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        }
        seedProjectionLagSamples($m);
    });

    $exit = \Illuminate\Support\Facades\Artisan::call('photon:perf:budget', [
        '--skip-benchmark' => true,
        '--json' => true,
        '--waiver' => 'TKT-1 reason',
    ]);

    expect($exit)->toBe(0);

    $output = \Illuminate\Support\Facades\Artisan::output();
    $jsonStart = strpos($output, '{');
    expect($jsonStart)->not->toBeFalse();
    $payload = json_decode(substr($output, $jsonStart), true);
    expect($payload)->toBeArray();
    expect($payload['waiver'])->toBe('TKT-1 reason');
    expect($payload['budget']['overallPassed'])->toBeFalse();
    $write = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::WRITE_LATENCY);
    expect($write['status'])->toBe('failed');
});

it('reports projection_lag as insufficient_samples on greenfield runs (no async projections yet)', function (): void {
    seedHistograms(function (Metrics $m): void {
        for ($i = 0; $i < 80; $i++) {
            $m->histogram(MetricNames::WRITE_LATENCY, 0.005, ['outcome' => 'ok']);
            $m->histogram(MetricNames::READ_LATENCY, 0.002, ['mode' => 'stream']);
        }
    });

    $exit = \Illuminate\Support\Facades\Artisan::call('photon:perf:budget', [
        '--skip-benchmark' => true,
        '--json' => true,
    ]);
    expect($exit)->toBe(1);

    $output = \Illuminate\Support\Facades\Artisan::output();
    $payload = json_decode(substr($output, (int) strpos($output, '{')), true);
    $lag = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::PROJECTION_LAG);
    expect($lag['status'])->toBe('insufficient_samples');
    expect($lag['reason'])->toBe('histogram_not_recorded');
    expect($payload['budget']['overallPassed'])->toBeFalse();
});

it('runs the real benchmark scenarios end-to-end and populates write/read histograms', function (): void {
    // Force re-resolution of EventStore/CommandBus via the in-memory exporter
    // we just bound, so write_latency / read_latency are recorded.
    $this->app->forgetInstance(\Init\Photon\VersionedState\EventStore::class);
    $this->app->forgetInstance(\Init\Photon\VersionedState\CommandBus::class);
    $this->app->forgetInstance(BenchmarkRunner::class);
    config(['photon.versioned_state.perf_budget.iterations' => 60]);

    $exit = \Illuminate\Support\Facades\Artisan::call('photon:perf:budget', ['--json' => true]);

    $output = \Illuminate\Support\Facades\Artisan::output();
    $payload = json_decode(substr($output, (int) strpos($output, '{')), true);

    expect($payload)->toBeArray();
    expect($payload['ranScenarios'])->toContain('write_latency');
    expect($payload['ranScenarios'])->toContain('read_latency');
    expect($payload['ranScenarios'])->toContain('projection_lag');

    $write = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::WRITE_LATENCY);
    $read = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::READ_LATENCY);
    $lag = collect($payload['budget']['entries'])->firstWhere('metric', MetricNames::PROJECTION_LAG);
    expect($write['sampleCount'])->toBeGreaterThanOrEqual(60);
    expect($read['sampleCount'])->toBeGreaterThanOrEqual(60);
    expect($lag['sampleCount'])->toBeGreaterThanOrEqual(60);
    // We DO NOT assert overallPassed — that depends on host Postgres latency,
    // which can be slower in CI than the production budget envelope. The
    // assertion that scenarios actually drove the production instrumentation
    // paths is the contract under test.
    expect($exit)->toBeIn([0, 1]);
});
