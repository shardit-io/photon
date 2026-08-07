<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Releases;

use DateTimeImmutable;
use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Events\DocumentLivePromoted;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;
use Init\Photon\VersionedState\Releases\ReleasePublishDriver;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;

/**
 * Promotes a page edit staged into a release onto the LIVE stream when the
 * release publishes — mirrors Init\Publication\Releases\PublicationReleasePublishDriver.
 *
 * Registered as the Document releasePublishDriver (see PagesServiceProvider).
 * ReleasePublisher::publish() walks every aggregate touched by the release and
 * invokes this driver; without it the publish aborts with "no release publish
 * driver". Appending DocumentLivePromoted on the live stream advances
 * current_payload (DocumentProjector::promoteReleaseToLive) while preserving any
 * independent local draft, which ReleasePublisher then hands to
 * StaleDraftDetector::markReleaseImpact to mark stale — that is the GAPS A6
 * reachability path (release impact -> stale draft -> the DocumentMergeSurfaceProvider
 * merge surface becomes prod-reachable).
 *
 * SCOPE: metadata payload only (the release carries the page document payload,
 * not a body snapshot — release-scoped bodies are a later slice), and the page
 * must already exist live (release-created pages are deferred, see the preview
 * driver). No actor stamping: the release publish runs under ReleaseMutationGuard
 * (possibly from a scheduled job with no request context), so the promote is a
 * system event — matching ProfileReleasePublishDriver.
 */
final class DocumentReleasePublishDriver implements ReleasePublishDriver
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentAggregateHydrator $aggregates,
    ) {}

    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry {
        if ($aggregate->aggregateType !== DocumentAggregate::TYPE) {
            throw new \LogicException(sprintf(
                'DocumentReleasePublishDriver cannot publish aggregate type [%s].',
                $aggregate->aggregateType,
            ));
        }

        $live = $this->aggregates->load($aggregate->aggregateId);

        if (! $live->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish page document [%s] from release [%s]: it has no live state (release-created pages are not supported yet).',
                $aggregate->aggregateId,
                $releaseId,
            ));
        }

        $release = $this->aggregates->loadForRelease($aggregate->aggregateId, $releaseId);

        if (! $release->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish missing staged page document [%s] from release [%s].',
                $aggregate->aggregateId,
                $releaseId,
            ));
        }

        $payload = $release->draftPayload() ?? $release->currentPayload();

        if ($payload === null) {
            throw new \LogicException(sprintf(
                'Cannot publish page document [%s] from release [%s]: the staged state carries no payload.',
                $aggregate->aggregateId,
                $releaseId,
            ));
        }

        // Pre-flight the route uniqueness constraint so a staged route rename that
        // collides with another live page fails with a clean domain error here
        // rather than an opaque UNIQUE(route) violation deep in the synchronous
        // projector dispatch (which would roll back the whole release publish).
        // Mirrors PublicationReleasePublishDriver's slug pre-check. page_key is
        // immutable (set at create, never in the release payload), and shadow pages
        // store their already-unique page_key as the route column, so only a real
        // (non-shadow) route can collide.
        $pageKey = (string) (DocumentView::query()->whereKey($aggregate->aggregateId)->value('page_key') ?? '');

        if (! ProfileShadowDocument::isShadowPageKey($pageKey)) {
            $route = is_string($payload['route'] ?? null) ? $payload['route'] : '/';

            $routeConflict = DocumentView::query()
                ->where('route', $route)
                ->whereKeyNot($aggregate->aggregateId)
                ->exists();

            if ($routeConflict) {
                throw new \LogicException(sprintf(
                    'Cannot publish release [%s]: page route [%s] is already used by another page.',
                    $releaseId,
                    $route,
                ));
            }
        }

        $liveVersionBefore = $live->version();

        $this->events->append(
            new DocumentLivePromoted(
                documentId: $aggregate->aggregateId,
                documentPayload: $payload,
                releaseId: $releaseId,
            ),
            DocumentAggregate::TYPE,
            $aggregate->aggregateId,
            $liveVersionBefore,
        );

        $liveVersionAfter = $liveVersionBefore + 1;

        return new ReleasePublishManifestEntry(
            aggregateType: DocumentAggregate::TYPE,
            aggregateId: $aggregate->aggregateId,
            releaseVersion: $releaseVersion,
            liveVersionBefore: $liveVersionBefore,
            liveVersionAfter: $liveVersionAfter,
            summary: [
                'name' => is_string($payload['name'] ?? null) && trim($payload['name']) !== ''
                    ? trim($payload['name'])
                    : 'Untitled page',
                'route' => is_string($payload['route'] ?? null) ? $payload['route'] : '/',
                'status' => DocumentAggregate::STATUS_PUBLISHED,
            ],
        );
    }
}
