<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\VersionedState\EventStore;

/**
 * Loads the event-sourced Document aggregate for the lifecycle handlers.
 *
 * Mirrors the shape of Init\Publication\Support\PublicationAggregateHydrator
 * but reuses the existing Document aggregate + EventStore snapshot path
 * (the same loadStreamFromSnapshot already exercised by CreateDocumentHandler
 * / UpdateDocumentMetadataHandler indirectly). Default-workspace only: there
 * is no per-release hydration here (release/branch scope is a later phase).
 */
final class DocumentAggregateHydrator
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function load(string $aggregateId): Document
    {
        return Document::rehydrate(
            $this->events->loadStreamFromSnapshot(Document::TYPE, $aggregateId),
        );
    }

    /**
     * Load the aggregate as staged inside a release: the live (base) stream with
     * the release-scoped events replayed on top. A1/P4 — used by the release
     * preview/publish drivers to materialize and promote a page edit bundled into
     * a release. Mirrors Init\Publication\Support\PublicationAggregateHydrator::loadForRelease.
     */
    public function loadForRelease(string $aggregateId, string $releaseId): Document
    {
        $aggregate = $this->load($aggregateId);

        foreach ($this->events->loadReleaseStream($releaseId, Document::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    /**
     * Replay the aggregate up to (and including) a specific event — used by the
     * merge surface to reconstruct the BASE state a stale draft was opened
     * against. Snapshot-free for correctness (a merge is infrequent); mirrors
     * Init\Publication\Support\PublicationAggregateHydrator::loadUpToEventWithoutSnapshot.
     */
    public function loadUpToEvent(string $aggregateId, string $eventId): Document
    {
        $aggregate = new Document;

        foreach ($this->events->loadStream(Document::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);

            if ($event->eventId === $eventId) {
                break;
            }
        }

        return $aggregate;
    }
}
