<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use Closure;
use Throwable;

/**
 * Test double that implements Tracer + Metrics by recording everything in
 * memory. Tests bind it as both Tracer::class and Metrics::class via the
 * container, then assert against the recorded data.
 *
 * NOT for production use. Span recording uses hrtime() for duration; if the
 * test environment does not expose hrtime() (PHP < 7.3 — out of scope, this
 * package requires PHP 8.4) the duration falls back to 0.0.
 */
final class InMemoryExporter implements Tracer, Metrics
{
    /** @var list<RecordedSpan> */
    private array $spans = [];

    /** @var array<string, array<string, int>> name → attrKey → count */
    private array $counters = [];

    /** @var array<string, array<string, list<float>>> name → attrKey → values */
    private array $histograms = [];

    /** @var array<string, array<string, float>> name → attrKey → latest value */
    private array $gauges = [];

    public function span(string $name, array $attributes, Closure $work): mixed
    {
        $startNs = hrtime(true);
        try {
            $result = $work();
            $this->spans[] = new RecordedSpan(
                $name,
                $attributes + ['outcome' => 'ok'],
                (hrtime(true) - $startNs) / 1_000_000_000,
            );
            return $result;
        } catch (Throwable $e) {
            $this->spans[] = new RecordedSpan(
                $name,
                $attributes + [
                    'outcome' => 'error',
                    'exception.class' => $e::class,
                    'exception.message' => $e->getMessage(),
                ],
                (hrtime(true) - $startNs) / 1_000_000_000,
            );
            throw $e;
        }
    }

    public function counter(string $name, int $delta = 1, array $attributes = []): void
    {
        $key = self::attrKey($attributes);
        $this->counters[$name][$key] = ($this->counters[$name][$key] ?? 0) + $delta;
    }

    public function histogram(string $name, float $valueSeconds, array $attributes = []): void
    {
        $key = self::attrKey($attributes);
        $this->histograms[$name][$key][] = $valueSeconds;
    }

    public function gauge(string $name, float $value, array $attributes = []): void
    {
        $this->gauges[$name][self::attrKey($attributes)] = $value;
    }

    /**
     * @return list<RecordedSpan>
     */
    public function spans(): array
    {
        return $this->spans;
    }

    /**
     * @return list<RecordedSpan>
     */
    public function spansNamed(string $name): array
    {
        return array_values(array_filter($this->spans, static fn (RecordedSpan $s): bool => $s->name === $name));
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function counterValue(string $name, array $attributes = []): int
    {
        return $this->counters[$name][self::attrKey($attributes)] ?? 0;
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     * @return list<float>
     */
    public function histogramValues(string $name, array $attributes = []): array
    {
        return $this->histograms[$name][self::attrKey($attributes)] ?? [];
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function gaugeValue(string $name, array $attributes = []): ?float
    {
        return $this->gauges[$name][self::attrKey($attributes)] ?? null;
    }

    /**
     * Raw histogram store: name → attrKey → list of values (seconds).
     *
     * @return array<string, array<string, list<float>>>
     */
    public function snapshotHistograms(): array
    {
        return $this->histograms;
    }

    /**
     * Raw gauge store: name → attrKey → latest value.
     *
     * @return array<string, array<string, float>>
     */
    public function snapshotGauges(): array
    {
        return $this->gauges;
    }

    public function reset(): void
    {
        $this->spans = [];
        $this->counters = [];
        $this->histograms = [];
        $this->gauges = [];
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    private static function attrKey(array $attributes): string
    {
        ksort($attributes);

        return json_encode($attributes, JSON_UNESCAPED_SLASHES) ?: '';
    }
}
