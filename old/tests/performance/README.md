# tests/performance/

Scaffolding for the versioned-state performance budget merge gate. The
benchmark **runner** and the package-shipped **scenarios** live in the
photon-foundation package:

- `pkg/php/photon-foundation/photon/src/VersionedState/Benchmark/BenchmarkScenario.php`
- `pkg/php/photon-foundation/photon/src/VersionedState/Benchmark/BenchmarkRunner.php`
- `pkg/php/photon-foundation/photon/src/VersionedState/Benchmark/Scenarios/`
  - `BenchmarkPing.php` — synthetic event used by the scenarios
  - `WriteLatencyScenario.php` — drives `EventStore::append`
  - `ReadLatencyScenario.php` — drives `EventStore::loadStream`
  - `ProjectionLagScenario.php` — provisional no-op until Phase 16

Why scenarios live in the package and not here:
- they need composer PSR-4 autoloading inside the laravel container
  (which mounts `tests/laravel`, not `tests/performance/`);
- keeping them in the package makes them reusable from any consumer that
  installs `init/photon` — not just this stand;
- `photon.versioned_state.perf_budget.scenarios` is the public extension
  point — host apps can append project-specific scenario class names by
  PSR-4-loading them and adding their FQCN to the config.

## Adding a scenario

1. Implement
   `Init\Photon\VersionedState\Benchmark\BenchmarkScenario` somewhere your
   app or package autoloads.
2. Append its FQCN to `config('photon.versioned_state.perf_budget.scenarios')`.
3. Drive whichever production paths populate the histograms you want
   covered (`MetricNames::WRITE_LATENCY`, `READ_LATENCY`,
   `PROJECTION_LAG`).
4. Re-run `php artisan photon:perf:budget --json` and confirm
   `ranScenarios` includes your scenario id and `sampleCount` for the
   relevant budget grew.

## Pest coverage

Behavioral tests for the gate and the artisan command live under
`tests/laravel/tests/Feature/Photon/VersionedState/Telemetry/`:

- `BudgetGateTest.php` — gate primitives + percentile math + status edges.
- `PerfBudgetCommandTest.php` — exit codes, --waiver, --json, and one
  end-to-end scenario run.

See `docs/runbook/performance-budget.md` for the policy, waiver flow, and
the Phase-16 / Polish-dashboards retune commitment.

## Saga compensation benchmark

The saga-compensation slice adds a lightweight in-process benchmark harness at
`tests/laravel/tests/Support/Benchmarks/saga_step_plan_benchmark.php`. It is
kept in the app repo because it exercises the cross-package `PaymentSaga` /
`SagaStepPlan` execution shape from the Laravel test container without booting
the full feature stack.

Replayable command:

`sh tests/nextjs/scripts/run-e2e-compose.sh run --rm laravel sh -lc 'cd /var/www && php tests/Support/Benchmarks/saga_step_plan_benchmark.php'`

The paired PHPUnit wrapper lives at
`tests/laravel/tests/Feature/Sagas/SagaStepPlanBenchmarkTest.php` and asserts
that the committed benchmark scenarios stay under the declared per-operation
ceiling while exercising the automatic `SagaStepPlan::execute()` unwind path
for retry, terminal-compensation, and compensation-failure flows.
