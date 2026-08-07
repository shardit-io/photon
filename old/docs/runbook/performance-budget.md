# Runbook — Performance budget merge gate

This page describes the merge-blocker performance budgets enforced by
`php artisan photon:perf:budget` and the `perf-budget` GitHub Actions
workflow. If your PR is failing the perf gate, the right answer is almost
always to find the regression — not to waive it. Use the waiver only when
you genuinely need to merge a known regression that has a tracked plan to
resolve.

## Budgets

The gate evaluates a `HistogramSnapshot` produced by the benchmark suite
against three budgets (defaults in
`Init\Photon\VersionedState\Telemetry\BudgetGate::defaults()`):

| Metric                              | Percentile | Threshold | Required |
|-------------------------------------|------------|-----------|----------|
| `photon.event_store.write_latency`  | p99        | 50 ms     | yes      |
| `photon.event_store.read_latency`   | p99        | 20 ms     | yes      |
| `photon.projection.lag`             | p95        | 1 s       | provisional (see below) |

All thresholds are stored in seconds inside the gate; the table above shows
human-readable units.

The gate emits four statuses per entry:

- `passed` — observed percentile ≤ threshold;
- `failed` — observed percentile > threshold;
- `skipped` — non-required budget, histogram not recorded;
- `insufficient_samples` — required budget present but below the
  minimum-sample floor (`BudgetGate::MIN_SAMPLES = 50`) — treated as
  failure, since silently green CI from a mis-wired benchmark is worse
  than loud red CI.

`failed` and `insufficient_samples` flip `overallPassed()` to false.

## Running locally

```sh
# in the laravel container (or anywhere the package is installed)
php artisan photon:perf:budget          # human table
php artisan photon:perf:budget --json   # CI-friendly JSON

# from the host (brings up the e2e laravel + postgres compose service)
pnpm --dir tests/nextjs test:perf-budget
```

The benchmark iteration count is configurable via
`PHOTON_PERF_BUDGET_ITERATIONS` (default 80; CI uses 120).

## Waiver flow

Sometimes a regression is intentional: a hot-path refactor, a known
infra-stability tradeoff, or a planned improvement that lands in the next
PR. To merge a known breach:

```sh
php artisan photon:perf:budget --waiver="PHOTON-123 hot-path refactor"
```

Rules:

1. **A ticket reference is required** in the waiver string. The CI workflow
   uploads `perf-budget.json` as an artifact on every run, so the waived
   breach is auditable.
2. The waiver flips the command's exit code to 0, but the `BudgetResult`
   itself is unchanged — failed entries stay `failed` in the JSON output.
3. Use sparingly. A waiver is a debt promise, not a free pass.

## Retune commitment

The `projection_lag` budget is currently **provisional**:

- It is registered with `required=false` in `BudgetGate::defaults()` so a
  greenfield run (no async projections yet) reports `skipped` rather than
  `insufficient_samples` and the gate stays green.
- Phase 16 (async projections — outbox + read-your-writes UX + idempotent
  workers) is the slice that lands the real `photon.projection.lag`
  measurement. When that slice merges, flip `required` to `true` in
  `defaults()` and remove the `ProjectionLagScenario` no-op stub.
- The Polish dashboards slice (final phase) re-tightens the value once
  representative production traffic is observed.

## CI workflow

`.github/workflows/perf-budget.yml` runs on every PR and main push. The
workflow:

1. brings up the e2e laravel + postgres_test compose stack;
2. runs `pnpm test:perf-budget` (which shells `php artisan
   photon:perf:budget --json` inside the laravel container);
3. uploads the JSON artifact regardless of pass/fail;
4. tears the stack down.

If the workflow fails, follow this triage order:

1. Read the JSON artifact — the `failed` entry's `observedSeconds` tells
   you how far over budget you are.
2. Reproduce locally with `pnpm test:perf-budget` (or directly inside the
   laravel container with `php artisan photon:perf:budget`).
3. Find the regression. The benchmark scenarios under
   `pkg/php/photon-foundation/photon/src/VersionedState/Benchmark/Scenarios/`
   exercise EventStore::append + loadStream paths — most regressions show
   up there before they show up in production.
4. If you genuinely need to merge a known regression, supply a waiver
   with a ticket reference (above).

## Contracts referenced

- `Init\Photon\VersionedState\Telemetry\BudgetGate`
- `Init\Photon\VersionedState\Telemetry\Budget`
- `Init\Photon\VersionedState\Telemetry\BudgetResult`
- `Init\Photon\VersionedState\Telemetry\HistogramSnapshot`
- `Init\Photon\VersionedState\Benchmark\BenchmarkScenario`
- `Init\Photon\VersionedState\Benchmark\BenchmarkRunner`
- `Init\Photon\Commands\PerfBudgetCommand` — `photon:perf:budget`
- pnpm script `test:perf-budget` (`tests/nextjs/package.json`)
- workflow `.github/workflows/perf-budget.yml`
