<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Backend-agnostic metrics facade. Counter values are non-negative deltas;
 * histogram values are seconds (matches OTel semantic convention for latency
 * histograms); gauge values are arbitrary floats.
 */
interface Metrics
{
    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function counter(string $name, int $delta = 1, array $attributes = []): void;

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function histogram(string $name, float $valueSeconds, array $attributes = []): void;

    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function gauge(string $name, float $value, array $attributes = []): void;
}
