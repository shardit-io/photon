<?php

declare(strict_types=1);

namespace Init\Publication\Projectors;

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Event;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Models\Publication;
use Init\Publication\Models\PublicationAnalyticsRollup;

final class PublicationAnalyticsRollupProjector extends AsyncProjector
{
    public function applyPublicationCreated(PublicationCreated $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationDraftSaved(PublicationDraftSaved $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationPublished(PublicationPublished $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationLivePromoted(PublicationLivePromoted $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationArchived(PublicationArchived $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationRestored(PublicationRestored $event): void
    {
        $this->refreshRollup($event);
    }

    public function applyPublicationDeleted(PublicationDeleted $event): void
    {
        $this->refreshRollup($event);
    }

    private function refreshRollup(Event $event): void
    {
        $this->once($event, function () use ($event): void {
            PublicationAnalyticsRollup::query()->updateOrCreate(
                ['scope' => 'global'],
                [
                    'draft_count' => Publication::query()->where('status', 'draft')->count(),
                    'published_count' => Publication::query()->where('status', 'published')->count(),
                    'archived_count' => Publication::query()->where('status', 'archived')->count(),
                    'last_event_id' => $event->eventId,
                    'last_processed_append_order' => $this->appendOrderFor($event->eventId),
                    'updated_at' => now(),
                ],
            );
        });
    }

    private function appendOrderFor(string $eventId): int
    {
        $appendOrder = DB::table('photon_events')
            ->where('event_id', $eventId)
            ->value('append_order');

        return is_numeric($appendOrder) ? (int) $appendOrder : 0;
    }
}
