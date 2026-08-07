<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Telemetry\BudgetGate;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\HistogramSnapshot;

it('accepts the partition-aware read budget at a 30ms p99 envelope', function (): void {
    $snapshot = new HistogramSnapshot([
        MetricNames::WRITE_LATENCY => array_fill(0, 80, 0.005),
        MetricNames::READ_LATENCY => array_fill(0, 80, 0.030),
        MetricNames::PROJECTION_LAG => array_fill(0, 80, 0.100),
    ]);

    $read = collect(BudgetGate::defaults()->evaluate($snapshot)->entries())
        ->firstWhere('metric', MetricNames::READ_LATENCY);

    expect($read->status)->toBe('passed');
});
