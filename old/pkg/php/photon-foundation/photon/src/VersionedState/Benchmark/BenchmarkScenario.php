<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark;

/**
 * One unit of representative load. Implementations should drive the same
 * code paths the production runtime uses (CommandBus, EventStore) so the
 * histograms recorded by existing telemetry instrumentation populate the
 * BudgetGate snapshot.
 *
 * Scenarios are intentionally shape-only — registration of concrete
 * scenarios happens via `photon.versioned_state.perf_budget.scenarios`
 * in the host config.
 */
interface BenchmarkScenario
{
    /** Stable identifier used in CLI output and CI logs. */
    public function id(): string;

    /** Run the workload. Throwing fails the perf-budget command. */
    public function run(): void;
}
