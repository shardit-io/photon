<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Pure evaluator: maps a HistogramSnapshot + Budget set to a BudgetResult.
 * No live SDK coupling — keeps CI offline-safe and unit tests deterministic.
 */
final class BudgetGate
{
    /** Minimum sample count below which a required budget is reported as
     *  insufficient_samples. Tightened by the Polish dashboards slice. */
    public const MIN_SAMPLES = 50;

    /**
     * @param  list<Budget>  $budgets
     */
    public function __construct(private array $budgets) {}

    /**
     * Slice-3 default budgets:
     *   write p99 < 50ms   (required)
     *   read  p99 < 35ms   (required)
     *   projection p95 < 1s (required)
     */
    public static function defaults(): self
    {
        return new self([
            new Budget(MetricNames::WRITE_LATENCY, 'p99', 0.050, required: true),
            new Budget(MetricNames::READ_LATENCY, 'p99', 0.035, required: true),
            new Budget(MetricNames::PROJECTION_LAG, 'p95', 1.000, required: true),
        ]);
    }

    public function evaluate(HistogramSnapshot $snapshot): BudgetResult
    {
        $entries = [];
        foreach ($this->budgets as $budget) {
            $values = $snapshot->values($budget->metric);

            if ($values === null) {
                $entries[] = new BudgetEntry(
                    metric: $budget->metric,
                    percentile: $budget->percentile,
                    thresholdSeconds: $budget->thresholdSeconds,
                    observedSeconds: null,
                    status: $budget->required
                        ? BudgetEntry::STATUS_INSUFFICIENT_SAMPLES
                        : BudgetEntry::STATUS_SKIPPED,
                    reason: 'histogram_not_recorded',
                    sampleCount: 0,
                );
                continue;
            }

            $count = count($values);

            if ($count < self::MIN_SAMPLES) {
                $entries[] = new BudgetEntry(
                    metric: $budget->metric,
                    percentile: $budget->percentile,
                    thresholdSeconds: $budget->thresholdSeconds,
                    observedSeconds: $count > 0 ? self::percentile($values, $budget->percentile) : null,
                    status: BudgetEntry::STATUS_INSUFFICIENT_SAMPLES,
                    reason: $count === 0
                        ? 'no_samples'
                        : sprintf('below_min_samples (%d<%d)', $count, self::MIN_SAMPLES),
                    sampleCount: $count,
                );
                continue;
            }

            $observed = self::percentile($values, $budget->percentile);
            $passed = $observed <= $budget->thresholdSeconds;

            $entries[] = new BudgetEntry(
                metric: $budget->metric,
                percentile: $budget->percentile,
                thresholdSeconds: $budget->thresholdSeconds,
                observedSeconds: $observed,
                status: $passed ? BudgetEntry::STATUS_PASSED : BudgetEntry::STATUS_FAILED,
                reason: $passed ? null : 'threshold_exceeded',
                sampleCount: $count,
            );
        }

        return new BudgetResult($entries);
    }

    /**
     * Linear-interpolation percentile (compatible with NumPy's default).
     *
     * @param  list<float>  $values
     */
    public static function percentile(array $values, string $percentile): float
    {
        $p = match ($percentile) {
            'p95' => 0.95,
            'p99' => 0.99,
            default => throw new \InvalidArgumentException("Unsupported percentile '{$percentile}'"),
        };

        $sorted = $values;
        sort($sorted);
        $n = count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        if ($n === 1) {
            return $sorted[0];
        }

        $rank = $p * ($n - 1);
        $lower = (int) floor($rank);
        $upper = (int) ceil($rank);
        if ($lower === $upper) {
            return $sorted[$lower];
        }
        $fraction = $rank - $lower;
        return $sorted[$lower] + ($sorted[$upper] - $sorted[$lower]) * $fraction;
    }
}
