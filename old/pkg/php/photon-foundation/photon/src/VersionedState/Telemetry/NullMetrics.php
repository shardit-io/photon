<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

final class NullMetrics implements Metrics
{
    public function counter(string $name, int $delta = 1, array $attributes = []): void {}

    public function histogram(string $name, float $valueSeconds, array $attributes = []): void {}

    public function gauge(string $name, float $value, array $attributes = []): void {}
}
