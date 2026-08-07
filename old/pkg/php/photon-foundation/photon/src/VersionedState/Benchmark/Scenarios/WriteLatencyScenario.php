<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark\Scenarios;

use Illuminate\Support\Str;
use Init\Photon\VersionedState\Benchmark\BenchmarkScenario;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

/**
 * Drives EventStore::append in a tight loop so write_latency histogram
 * gets populated above MIN_SAMPLES. Each iteration appends to a fresh
 * aggregate_id so concurrency primitives are exercised, not bypassed.
 */
final class WriteLatencyScenario implements BenchmarkScenario
{
    public function __construct(
        private readonly EventStore $store,
        private readonly EventTypeRegistry $types,
    ) {}

    public function id(): string
    {
        return 'write_latency';
    }

    public function run(): void
    {
        $this->types->register(BenchmarkPing::class);

        $iterations = (int) config('photon.versioned_state.perf_budget.iterations', 80);

        for ($i = 0; $i < $iterations; $i++) {
            $aggregateId = (string) Str::uuid7();
            $this->store->append(
                new BenchmarkPing($aggregateId, $i),
                aggregateType: 'benchmark_ping',
                aggregateId: $aggregateId,
                expectedAggregateVersion: 0,
            );
        }
    }
}
