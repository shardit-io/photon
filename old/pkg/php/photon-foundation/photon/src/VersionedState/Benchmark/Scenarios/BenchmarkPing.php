<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Benchmark\Scenarios;

use Init\Photon\VersionedState\Event;

/**
 * Synthetic event used by the benchmark scenarios. Carries no domain meaning
 * — it exists only to drive EventStore::append/loadStream so the existing
 * write_latency / read_latency histograms get populated.
 */
final class BenchmarkPing extends Event
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly int $sequence,
    ) {
        parent::__construct();
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
