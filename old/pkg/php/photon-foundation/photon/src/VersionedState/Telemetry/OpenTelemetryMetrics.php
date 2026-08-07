<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * OpenTelemetry-backed Metrics. Same construction guard contract as
 * OpenTelemetryTracer: RootServiceProvider only instantiates this when the
 * SDK is installed and telemetry is enabled.
 *
 * Counter / histogram / gauge instruments are lazily created on first use
 * and cached by name so we don't pay the cost on disabled metrics. Histogram
 * values are passed through verbatim (seconds — matching MetricNames doc).
 */
final class OpenTelemetryMetrics implements Metrics
{
    /** @var object|null OpenTelemetry\API\Metrics\MeterInterface */
    private readonly ?object $meter;

    /** @var array<string, object> */
    private array $counters = [];
    /** @var array<string, object> */
    private array $histograms = [];
    /** @var array<string, object> */
    private array $gauges = [];

    public function __construct(?object $meter = null)
    {
        $this->meter = $meter;
    }

    public function counter(string $name, int $delta = 1, array $attributes = []): void
    {
        if ($this->meter === null) {
            return;
        }

        $instrument = $this->counters[$name] ??= $this->meter->createCounter($name);
        $instrument->add($delta, $attributes);
    }

    public function histogram(string $name, float $valueSeconds, array $attributes = []): void
    {
        if ($this->meter === null) {
            return;
        }

        $instrument = $this->histograms[$name] ??= $this->meter->createHistogram($name, 's');
        $instrument->record($valueSeconds, $attributes);
    }

    public function gauge(string $name, float $value, array $attributes = []): void
    {
        if ($this->meter === null) {
            return;
        }

        // OTel SDK's synchronous gauge (UpDownCounter delta) — record absolute
        // by emitting an observation. createGauge is the synchronous gauge
        // helper present in open-telemetry/sdk >= 1.1.
        $instrument = $this->gauges[$name] ??= $this->meter->createGauge($name);
        $instrument->record($value, $attributes);
    }
}
