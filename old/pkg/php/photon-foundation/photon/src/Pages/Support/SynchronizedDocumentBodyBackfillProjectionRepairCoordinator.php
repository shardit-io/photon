<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Illuminate\Support\Facades\DB;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\VersionedState\EventStore;

final class SynchronizedDocumentBodyBackfillProjectionRepairCoordinator implements DocumentBodyBackfillProjectionRepairCoordinator
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentBodyBackfillProjectionRepairer $repairer,
    ) {}

    public function repairIfStillCurrent(DocumentBodyBackfillProjectionRepair $repair, int $appendOrder): bool
    {
        $this->events->lockAndReadVersion(DocumentBody::TYPE, $repair->aggregateId);

        DocumentBodyView::query()
            ->whereKey($repair->aggregateId)
            ->lockForUpdate()
            ->get(['id']);

        $latestAppendOrder = DB::table(EventStore::TABLE)
            ->where(EventStore::TABLE.'.aggregate_type', DocumentBody::TYPE)
            ->where(EventStore::TABLE.'.event_type', DocumentBodyApplied::class)
            ->where(EventStore::TABLE.'.aggregate_id', $repair->aggregateId)
            ->whereRaw("{$this->localeSqlExpression()} = ?", [$repair->locale])
            ->orderByDesc(EventStore::TABLE.'.append_order')
            ->lockForUpdate()
            ->value(EventStore::TABLE.'.append_order');

        if ((int) $latestAppendOrder !== $appendOrder) {
            return false;
        }

        $this->repairer->repair($repair);

        return true;
    }

    private function localeSqlExpression(): string
    {
        return "lower(coalesce(nullif(metadata->>'body_locale', ''), nullif(payload->>'locale', ''), 'en'))";
    }
}
