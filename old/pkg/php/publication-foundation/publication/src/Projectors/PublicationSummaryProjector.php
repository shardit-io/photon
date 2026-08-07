<?php

declare(strict_types=1);

namespace Init\Publication\Projectors;

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\CompositeProjector;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\PublicationTermMembership;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftDiscarded;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Events\PublicationStateRestored;
use Init\Publication\Events\PublicationTermMembershipReplaced;
use Init\Publication\Models\Publication;
use Init\Publication\Models\PublicationSummary;
use Init\Publication\Models\PublicationSummaryTerm;

final class PublicationSummaryProjector extends CompositeProjector
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    protected function resolveAffectedProjectionKeys(Event $event): iterable
    {
        return match (true) {
            $event instanceof PublicationCreated,
            $event instanceof PublicationDraftSaved,
            $event instanceof PublicationLivePromoted,
            $event instanceof PublicationDraftDiscarded,
            $event instanceof PublicationPublished,
            $event instanceof PublicationArchived,
            $event instanceof PublicationRestored,
            $event instanceof PublicationDeleted,
            $event instanceof PublicationStateRestored,
            $event instanceof PublicationCorrected,
            $event instanceof PublicationTermMembershipReplaced => [$event->publicationId],
            default => [],
        };
    }

    protected function rebuildProjectionForKey(int|string $key): void
    {
        $publicationId = (string) $key;
        $publication = Publication::liveQuery()->find($publicationId);

        if (! $publication instanceof Publication) {
            PublicationSummaryTerm::query()->where('publication_id', $publicationId)->delete();
            PublicationSummary::query()->where('publication_id', $publicationId)->delete();

            return;
        }

        $membership = $this->loadMembership($publicationId);

        PublicationSummary::query()->updateOrCreate(
            ['publication_id' => $publicationId],
            [
                'entity_code' => $publication->entity_code,
                'slug' => $publication->slug,
                'status' => $publication->status?->value,
                'published_at' => $publication->published_at,
                'created_at' => $publication->created_at,
                'updated_at' => $publication->updated_at,
                'current_aggregate_version' => $publication->current_aggregate_version,
                'draft_aggregate_version' => $publication->draft_aggregate_version,
                'membership_aggregate_version' => $membership->version(),
            ],
        );

        PublicationSummaryTerm::query()->where('publication_id', $publicationId)->delete();

        $rows = [];
        $timestamp = now();

        foreach ($membership->categoryTermIds() as $termId) {
            $rows[] = [
                'publication_id' => $publicationId,
                'kind' => PublicationSummaryTerm::KIND_CATEGORY,
                'taxonomy_term_id' => $termId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        foreach ($membership->tagTermIds() as $termId) {
            $rows[] = [
                'publication_id' => $publicationId,
                'kind' => PublicationSummaryTerm::KIND_TAG,
                'taxonomy_term_id' => $termId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($rows !== []) {
            DB::table('publication_summary_terms')->insert($rows);
        }
    }

    private function loadMembership(string $publicationId): PublicationTermMembership
    {
        $aggregate = new PublicationTermMembership;

        foreach ($this->events->loadStream(PublicationTermMembership::TYPE, $publicationId) as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }
}
