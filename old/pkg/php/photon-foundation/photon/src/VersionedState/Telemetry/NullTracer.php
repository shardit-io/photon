<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use Closure;

/**
 * Default tracer: invokes the closure verbatim, allocates nothing, never
 * touches OpenTelemetry classes. Active when telemetry.enabled=false (the
 * default) so consumers without the open-telemetry/* SDK installed run at
 * zero instrumentation cost.
 */
final class NullTracer implements Tracer
{
    public function span(string $name, array $attributes, Closure $work): mixed
    {
        return $work();
    }
}
