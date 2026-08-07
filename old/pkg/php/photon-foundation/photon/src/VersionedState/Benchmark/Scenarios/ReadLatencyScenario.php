<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark\Scenarios;

use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Benchmark\BenchmarkScenario;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

/**
 * Seeds N aggregates, then loads each stream so read_latency histogram
 * (mode='stream') gets populated.
 */
final class ReadLatencyScenario implements BenchmarkScenario
{
    public function __construct(
        private readonly EventStore $store,
        private readonly EventTypeRegistry $types,
    ) {}

    public function id(): string
    {
        return 'read_latency';
    }

    public function run(): void
    {
        $this->types->register(BenchmarkPing::class);

        $iterations = (int) config('photon.versioned_state.perf_budget.iterations', 80);
        $monthAnchor = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('first day of this month')
            ->setTime(12, 0);

        $aggregateIds = [];
        for ($i = 0; $i < $iterations; $i++) {
            $aggregateId = (string) Str::uuid7();
            $aggregateIds[] = $aggregateId;
            // Keep benchmark writes inside hot partitions regardless of the
            // wall-clock date so the scenario remains green across months/years.
            $recordedAt = $monthAnchor->modify(sprintf('+%d minutes', $i));
            $this->store->append(
                new BenchmarkPing($aggregateId, $i),
                aggregateType: 'benchmark_ping',
                aggregateId: $aggregateId,
                expectedAggregateVersion: 0,
                context: new AppendContext(
                    effectiveAt: $recordedAt,
                    recordedAt: $recordedAt,
                ),
            );
        }

        foreach ($aggregateIds as $aggregateId) {
            // iterator_to_array forces full traversal so the histogram value
            // covers actual deserialization, not just the prepared query.
            iterator_to_array($this->store->loadStream('benchmark_ping', $aggregateId));
        }
    }
}
