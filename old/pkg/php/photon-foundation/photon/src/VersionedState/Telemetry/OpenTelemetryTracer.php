<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

use Closure;
use Throwable;

/**
 * OpenTelemetry-backed Tracer.
 *
 * Construction is guarded by RootServiceProvider — this class is only
 * instantiated when:
 *   - config('photon.versioned_state.telemetry.enabled') === true
 *   - exporter === 'otlp'
 *   - the open-telemetry/sdk classes are installed (class_exists check)
 *
 * The SDK ships as a composer 'suggest', not 'require', so consumers without
 * an OTLP backend pay no dependency cost.
 *
 * On exporter failure (closed port, DNS failure, OTLP collector down) the
 * underlying TracerProvider swallows the error — business calls MUST NOT
 * propagate transport faults.
 */
final class OpenTelemetryTracer implements Tracer
{
    /** @var object|null OpenTelemetry\API\Trace\TracerInterface */
    private readonly ?object $sdkTracer;

    /**
     * @param  object|null  $sdkTracer  An \OpenTelemetry\API\Trace\TracerInterface
     *                                  if the SDK is installed; null falls back
     *                                  to no-op behavior.
     */
    public function __construct(?object $sdkTracer = null)
    {
        $this->sdkTracer = $sdkTracer;
    }

    public function span(string $name, array $attributes, Closure $work): mixed
    {
        if ($this->sdkTracer === null) {
            return $work();
        }

        $span = $this->sdkTracer
            ->spanBuilder($name)
            ->startSpan();

        $scope = $span->activate();

        try {
            foreach ($attributes as $key => $value) {
                $span->setAttribute((string) $key, $value);
            }

            $result = $work();
            $span->setAttribute('outcome', 'ok');

            return $result;
        } catch (Throwable $e) {
            $span->setAttribute('outcome', 'error');
            $span->setAttribute('exception.class', $e::class);
            $span->setAttribute('exception.message', $e->getMessage());
            $span->recordException($e);
            // StatusCode::STATUS_CODE_ERROR == 'Error' constant — looked up
            // dynamically so the class_exists guard at the SDK boundary is
            // the only place that touches OTel symbols.
            $span->setStatus('Error', $e->getMessage());
            throw $e;
        } finally {
            $scope->detach();
            $span->end();
        }
    }
}
