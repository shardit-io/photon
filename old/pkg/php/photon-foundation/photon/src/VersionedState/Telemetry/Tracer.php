<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use Closure;
use Throwable;

/**
 * Backend-agnostic tracing facade.
 *
 * span() runs $work inside a recording span: on normal return, the span is
 * tagged outcome=ok and closed; on a thrown exception, the span is tagged
 * outcome=error with exception class/message recorded, then the original
 * exception is rethrown verbatim. Implementations MUST NOT swallow.
 */
interface Tracer
{
    /**
     * @param  array<string, scalar|null>  $attributes
     * @template T
     * @param  Closure():T  $work
     * @return T
     *
     * @throws Throwable
     */
    public function span(string $name, array $attributes, Closure $work): mixed;
}
