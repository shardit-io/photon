<?php

declare(strict_types=1);

namespace Init\PublicationVectorIndexing\Projectors;

use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Publication\Models\Publication;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Models\PublicationTranslation;
use Init\PublicationVectorIndexing\Indexes\PublicationVectorIndex;
use Init\PublicationVectorIndexing\Models\PublicationSearchDocument;
use Init\VectorIndexing\Actions\EnqueueVectorIndexSyncAction;
use Init\VectorIndexing\Enums\VectorIndexSyncOperation;

final class PublicationSearchProjector extends AsyncProjector
{
    public function __construct(
        private readonly EnqueueVectorIndexSyncAction $enqueueSync,
        private readonly ProjectorContext $context,
    ) {}

    public function applyPublicationCreated(PublicationCreated $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationDraftSaved(PublicationDraftSaved $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationPublished(PublicationPublished $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationLivePromoted(PublicationLivePromoted $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationArchived(PublicationArchived $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationRestored(PublicationRestored $event): void
    {
        $this->refreshPublicDocument($event, $event->publicationId);
    }

    public function applyPublicationDeleted(PublicationDeleted $event): void
    {
        $this->once($event, function () use ($event): void {
            PublicationSearchDocument::query()->whereKey($event->publicationId)->delete();

            if ($this->isReplaying()) {
                return;
            }

            $this->enqueueSync->enqueue(
                PublicationVectorIndex::KEY,
                $event->publicationId,
                VectorIndexSyncOperation::DELETE,
            );
        });
    }

    private function refreshPublicDocument(Event $event, string $publicationId): void
    {
        $this->once($event, function () use ($event, $publicationId): void {
            $publication = Publication::query()
                ->publiclyVisible()
                ->withTranslation()
                ->with('translations')
                ->find($publicationId);

            if (! $publication instanceof Publication) {
                $removed = PublicationSearchDocument::query()->whereKey($publicationId)->delete();

                if ($removed > 0 && ! $this->isReplaying()) {
                    $this->enqueueSync->enqueue(
                        PublicationVectorIndex::KEY,
                        $publicationId,
                        VectorIndexSyncOperation::DELETE,
                    );
                }

                return;
            }

            PublicationSearchDocument::query()->updateOrCreate(
                ['publication_id' => $publicationId],
                [
                    'entity_code' => $publication->entity_code,
                    'slug' => $publication->slug,
                    'status' => 'published',
                    'last_event_id' => $event->eventId,
                    'aggregate_version' => $this->aggregateVersion(),
                    'search_text' => $this->searchText($publication),
                ],
            );

            if ($this->isReplaying()) {
                return;
            }

            $this->enqueueSync->enqueue(
                PublicationVectorIndex::KEY,
                $publicationId,
                VectorIndexSyncOperation::UPSERT,
            );
        });
    }

    private function searchText(Publication $publication): string
    {
        $parts = [];

        /** @var PublicationTranslation $translation */
        foreach ($publication->translations->sortBy('locale') as $translation) {
            $parts[] = (string) $translation->locale;
            $parts[] = (string) $translation->title;
            $parts[] = (string) $translation->excerpt;
        }

        return trim(implode("\n", array_filter($parts, static fn (string $value): bool => $value !== '')));
    }

    private function aggregateVersion(): int
    {
        return max(0, (int) ($this->context->currentDispatch()?->aggregateVersion ?? 0));
    }
}
