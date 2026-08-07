<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use InvalidArgumentException;

/**
 * One declarative budget entry consumed by BudgetGate.
 *
 * Thresholds are stored in seconds to match histogram values produced by
 * {@see Metrics::histogram()} (which the rest of the package records in
 * seconds — see {@see MetricNames}).
 *
 * required=false marks a provisional budget that is allowed to be missing
 * from the histogram snapshot (e.g. projection_lag before Phase 16 lands).
 */
final class Budget
{
    public function __construct(
        public string $metric,
        public string $percentile,
        public float $thresholdSeconds,
        public bool $required = true,
    ) {
        if ($percentile !== 'p95' && $percentile !== 'p99') {
            throw new InvalidArgumentException("Unsupported percentile '{$percentile}', expected p95|p99");
        }
        if ($thresholdSeconds <= 0.0) {
            throw new InvalidArgumentException('thresholdSeconds must be > 0');
        }
        if ($metric === '') {
            throw new InvalidArgumentException('metric must be non-empty');
        }
    }
}
