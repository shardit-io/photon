<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use InvalidArgumentException;

/**
 * Immutable values-by-metric snapshot in seconds. Used as the only input
 * type to {@see BudgetGate::evaluate()} so the gate has no live SDK
 * coupling and unit tests stay deterministic.
 *
 * Sample lists are flattened across all attribute combinations recorded
 * for a given metric (e.g. write_latency for both outcome=ok and
 * outcome=error contribute to the same percentile).
 */
final class HistogramSnapshot
{
    /** @var array<string, list<float>> */
    private array $valuesByMetric;

    /**
     * @param  array<string, list<float>>  $valuesByMetric  values in seconds
     */
    public function __construct(array $valuesByMetric)
    {
        $normalized = [];
        foreach ($valuesByMetric as $metric => $values) {
            if (! is_string($metric) || $metric === '') {
                throw new InvalidArgumentException('Metric name must be a non-empty string');
            }
            $list = [];
            foreach ($values as $v) {
                if (! is_int($v) && ! is_float($v)) {
                    throw new InvalidArgumentException("Histogram values for '{$metric}' must be numeric");
                }
                $list[] = (float) $v;
            }
            $normalized[$metric] = $list;
        }
        $this->valuesByMetric = $normalized;
    }

    /**
     * @return list<float>|null  null when the metric was never recorded;
     *                            empty list when recorded but with no samples.
     */
    public function values(string $metric): ?array
    {
        return $this->valuesByMetric[$metric] ?? null;
    }

    /**
     * Build a snapshot from an InMemoryExporter, flattening all attribute
     * variants of each histogram into one value list. Gauges with the same
     * name contribute their latest value as a single sample so PROJECTION_LAG
     * (a gauge in current instrumentation) participates in the snapshot.
     */
    public static function fromInMemoryExporter(InMemoryExporter $exporter): self
    {
        $values = [];

        foreach ($exporter->snapshotHistograms() as $name => $byAttr) {
            $flat = [];
            foreach ($byAttr as $vs) {
                foreach ($vs as $v) {
                    $flat[] = (float) $v;
                }
            }
            $values[$name] = $flat;
        }

        foreach ($exporter->snapshotGauges() as $name => $byAttr) {
            // Treat each recorded gauge value as one sample; merges with
            // any histogram of the same name should that ever happen.
            $existing = $values[$name] ?? [];
            foreach ($byAttr as $v) {
                $existing[] = (float) $v;
            }
            $values[$name] = $existing;
        }

        return new self($values);
    }
}
