<?php

declare(strict_types=1);

namespace Init\Photon\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Init\Photon\VersionedState\Audit\ComplianceExportConsoleAccess;
use Init\Photon\VersionedState\Audit\ComplianceExporter;
use Init\Photon\VersionedState\Benchmark\BenchmarkRunner;
use Init\Photon\VersionedState\Benchmark\BenchmarkScenario;
use Init\Photon\VersionedState\Telemetry\BudgetGate;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\OpenTelemetryMetrics;
use Init\Photon\VersionedState\Telemetry\OpenTelemetryTracer;
use Init\Photon\VersionedState\Telemetry\Tracer;

/**
 * Telemetry, audit, benchmark, and compliance-export bindings.
 */
class TelemetryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(InMemoryExporter::class);
        $this->app->singleton(BudgetGate::class, fn () => BudgetGate::defaults());
        $this->app->singleton(BenchmarkRunner::class, function ($app) {
            $scenarios = [];
            foreach ((array) config('photon.versioned_state.perf_budget.scenarios', []) as $entry) {
                if (is_string($entry)) {
                    $instance = $app->make($entry);
                } elseif (is_object($entry) && $entry instanceof BenchmarkScenario) {
                    $instance = $entry;
                } else {
                    continue;
                }
                if ($instance instanceof BenchmarkScenario) {
                    $scenarios[] = $instance;
                }
            }

            return new BenchmarkRunner($scenarios, $app->make(InMemoryExporter::class));
        });
        $this->app->singleton(Tracer::class, function ($app) {
            return $this->resolveTracer($app);
        });
        $this->app->singleton(Metrics::class, function ($app) {
            return $this->resolveMetrics($app);
        });

        $this->app->singleton(ComplianceExportConsoleAccess::class, function () {
            return new ComplianceExportConsoleAccess(
                (bool) config('photon.versioned_state.audit.console_export_enabled', false),
            );
        });
        $this->app->singleton(ComplianceExporter::class);
    }

    private function resolveTracer(Application $app): Tracer
    {
        $config = (array) config('photon.versioned_state.telemetry', []);
        if (! ($config['enabled'] ?? false)) {
            return new NullTracer;
        }

        $exporter = (string) ($config['exporter'] ?? 'noop');

        if ($exporter === 'inmemory') {
            return $app->make(InMemoryExporter::class);
        }

        if ($exporter === 'otlp' && class_exists('\\OpenTelemetry\\SDK\\Trace\\TracerProvider')) {
            // Construct minimal OTel provider via the SDK builder.
            // Wrapped in a try so a misconfigured SDK still falls back to no-op.
            try {
                $tracerProviderClass = '\\OpenTelemetry\\SDK\\Trace\\TracerProvider';
                $provider = new $tracerProviderClass;
                $sdkTracer = $provider->getTracer((string) ($config['service_name'] ?? 'photon'));

                return new OpenTelemetryTracer($sdkTracer);
            } catch (\Throwable) {
                return new NullTracer;
            }
        }

        return new NullTracer;
    }

    private function resolveMetrics(Application $app): Metrics
    {
        $config = (array) config('photon.versioned_state.telemetry', []);
        if (! ($config['enabled'] ?? false)) {
            return new NullMetrics;
        }

        $exporter = (string) ($config['exporter'] ?? 'noop');

        if ($exporter === 'inmemory') {
            return $app->make(InMemoryExporter::class);
        }

        if ($exporter === 'otlp' && class_exists('\\OpenTelemetry\\SDK\\Metrics\\MeterProvider')) {
            try {
                $meterProviderClass = '\\OpenTelemetry\\SDK\\Metrics\\MeterProvider';
                $provider = new $meterProviderClass;
                $meter = $provider->getMeter((string) ($config['service_name'] ?? 'photon'));

                return new OpenTelemetryMetrics($meter);
            } catch (\Throwable) {
                return new NullMetrics;
            }
        }

        return new NullMetrics;
    }
}
