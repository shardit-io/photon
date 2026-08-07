<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Test-only value object exposed by InMemoryExporter so assertions can
 * inspect span name + attributes + outcome without coupling to a real
 * OpenTelemetry SDK type.
 */
final class RecordedSpan
{
    /**
     * @param  array<string, scalar|null>  $attributes
     */
    public function __construct(
        public readonly string $name,
        public readonly array $attributes,
        public readonly float $durationSeconds,
    ) {}
}
