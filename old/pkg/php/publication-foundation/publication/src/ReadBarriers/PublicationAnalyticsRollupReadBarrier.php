<?php

declare(strict_types=1);

namespace Init\Publication\ReadBarriers;

use Illuminate\Database\ConnectionInterface;
use Init\Photon\Jobs\DrainEventOutbox;
use Init\Photon\VersionedState\Async\ReadBarrier;
use Init\Publication\Models\PublicationAnalyticsRollup;
use Init\Publication\Projectors\PublicationAnalyticsRollupProjector;

final class PublicationAnalyticsRollupReadBarrier implements ReadBarrier
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function surface(): string
    {
        return 'publication.analytics.rollup';
    }

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        $requiredAppendOrder = $this->appendOrderFor($lastRecordedEventId);

        if ($requiredAppendOrder === null) {
            return false;
        }

        $rollup = PublicationAnalyticsRollup::query()->find('global');

        return $rollup instanceof PublicationAnalyticsRollup
            && (int) $rollup->last_processed_append_order >= $requiredAppendOrder;
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void
    {
        DrainEventOutbox::dispatchSync(
            limit: (int) config('photon.versioned_state.async.drain_job_limit', 100),
            projectors: [PublicationAnalyticsRollupProjector::class],
            untilEventId: $lastRecordedEventId,
        );
    }

    private function appendOrderFor(string $eventId): ?int
    {
        $appendOrder = $this->db->table('photon_events')
            ->where('event_id', $eventId)
            ->value('append_order');

        return is_numeric($appendOrder) ? (int) $appendOrder : null;
    }
}
