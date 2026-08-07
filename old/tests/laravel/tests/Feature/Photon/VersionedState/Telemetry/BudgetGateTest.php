<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Telemetry\Budget;
use Init\Photon\VersionedState\Telemetry\BudgetEntry;
use Init\Photon\VersionedState\Telemetry\BudgetGate;
use Init\Photon\VersionedState\Telemetry\HistogramSnapshot;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\MetricNames;

/**
 * @return list<float>  60 evenly-distributed values 0.001..0.060 seconds — p99=0.05941
 */
function fastSamples(): array
{
    $out = [];
    for ($i = 1; $i <= 60; $i++) {
        $out[] = $i / 1000.0;
    }
    return $out;
}

it('passes all three budgets when observed values are well under the threshold', function (): void {
    $writes = array_fill(0, 80, 0.005);   // 5 ms — well under 50 ms p99
    $reads = array_fill(0, 80, 0.002);   // 2 ms — well under 20 ms p99
    $lags = array_fill(0, 80, 0.100);    // 100 ms — well under 1 s p95
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => $writes,
        MetricNames::READ_LATENCY => $reads,
        MetricNames::PROJECTION_LAG => $lags,
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    expect($result->overallPassed())->toBeTrue();
    $byMetric = collect($result->entries())->keyBy('metric');
    expect($byMetric[MetricNames::WRITE_LATENCY]->status)->toBe(BudgetEntry::STATUS_PASSED);
    expect($byMetric[MetricNames::READ_LATENCY]->status)->toBe(BudgetEntry::STATUS_PASSED);
    expect($byMetric[MetricNames::PROJECTION_LAG]->status)->toBe(BudgetEntry::STATUS_PASSED);
    expect($byMetric[MetricNames::PROJECTION_LAG]->reason)->toBeNull();
});

it('fails the write budget when p99 exceeds 50ms', function (): void {
    // 100 samples with the top 2% over budget so p99 lands above 50ms.
    $samples = array_fill(0, 90, 0.005);
    $samples = array_merge($samples, array_fill(0, 10, 0.080));
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => $samples,
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.002),
        MetricNames::PROJECTION_LAG => array_fill(0, 80, 0.100),
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    expect($result->overallPassed())->toBeFalse();
    $write = collect($result->entries())->firstWhere('metric', MetricNames::WRITE_LATENCY);
    expect($write->status)->toBe(BudgetEntry::STATUS_FAILED);
    expect($write->observedSeconds)->toBeGreaterThan(0.050);
    expect($write->reason)->toBe('threshold_exceeded');
});

it('fails the read budget when p99 exceeds 20ms', function (): void {
    $samples = array_fill(0, 90, 0.001);
    $samples = array_merge($samples, array_fill(0, 10, 0.040));
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => array_fill(0, 80, 0.005),
        MetricNames::READ_LATENCY => $samples,
        MetricNames::PROJECTION_LAG => array_fill(0, 80, 0.100),
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    expect($result->overallPassed())->toBeFalse();
    $read = collect($result->entries())->firstWhere('metric', MetricNames::READ_LATENCY);
    expect($read->status)->toBe(BudgetEntry::STATUS_FAILED);
    expect($read->observedSeconds)->toBeGreaterThan(0.020);
});

it('marks projection_lag as insufficient_samples when missing on greenfield', function (): void {
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => array_fill(0, 80, 0.005),
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.002),
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    $lag = collect($result->entries())->firstWhere('metric', MetricNames::PROJECTION_LAG);
    expect($lag->status)->toBe(BudgetEntry::STATUS_INSUFFICIENT_SAMPLES);
    expect($lag->reason)->toBe('histogram_not_recorded');
    expect($result->overallPassed())->toBeFalse();
});

it('returns insufficient_samples for a required budget that is empty', function (): void {
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => [], // present but empty
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.002),
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    $write = collect($result->entries())->firstWhere('metric', MetricNames::WRITE_LATENCY);
    expect($write->status)->toBe(BudgetEntry::STATUS_INSUFFICIENT_SAMPLES);
    expect($result->overallPassed())->toBeFalse();
});

it('returns insufficient_samples for a required budget below the minimum sample floor', function (): void {
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => array_fill(0, 5, 0.005), // below MIN_SAMPLES=50
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.002),
    ]);

    $result = BudgetGate::defaults()->evaluate($snapshot);

    $write = collect($result->entries())->firstWhere('metric', MetricNames::WRITE_LATENCY);
    expect($write->status)->toBe(BudgetEntry::STATUS_INSUFFICIENT_SAMPLES);
    expect($write->sampleCount)->toBe(5);
});

it('computes p95 / p99 with linear interpolation matching numpy default', function (): void {
    $values = [];
    for ($i = 1; $i <= 100; $i++) {
        $values[] = $i / 1000.0;
    }
    // p95 -> rank=94.05 -> 0.095 + 0.05*(0.096-0.095) = 0.09505
    expect(BudgetGate::percentile($values, 'p95'))->toEqualWithDelta(0.09505, 1e-9);
    // p99 -> rank=98.01 -> 0.099 + 0.01*(0.100-0.099) = 0.09901
    expect(BudgetGate::percentile($values, 'p99'))->toEqualWithDelta(0.09901, 1e-9);
});

it('builds a snapshot from InMemoryExporter, flattening attribute variants and including gauges', function (): void {
    $exporter = new InMemoryExporter;

    foreach (range(1, 30) as $i) {
        $exporter->histogram(MetricNames::WRITE_LATENCY, $i / 1000.0, ['outcome' => 'ok']);
    }
    foreach (range(1, 20) as $i) {
        $exporter->histogram(MetricNames::WRITE_LATENCY, $i / 1000.0, ['outcome' => 'error']);
    }
    $exporter->gauge(MetricNames::PROJECTION_LAG, 0.42, ['projector' => 'x']);

    $snapshot = HistogramSnapshot::fromInMemoryExporter($exporter);

    expect(count($snapshot->values(MetricNames::WRITE_LATENCY)))->toBe(50);
    expect($snapshot->values(MetricNames::PROJECTION_LAG))->toBe([0.42]);
});

it('rejects an invalid percentile via Budget constructor', function (): void {
    expect(fn () => new Budget(MetricNames::WRITE_LATENCY, 'p50', 0.05))
        ->toThrow(InvalidArgumentException::class);
});
