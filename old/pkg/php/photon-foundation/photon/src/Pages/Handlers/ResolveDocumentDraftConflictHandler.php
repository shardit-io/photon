<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Commands\ResolveDocumentDraftConflict;
use Init\Photon\Pages\Releases\DocumentMergeSurfaceProvider;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentMutationGuard;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;

/**
 * Resolves a stale page draft via per-field selections (draft vs current).
 *
 * Mirrors Init\Publication\Handlers\ResolvePublicationDraftConflictHandler and
 * injects the concrete DocumentMergeSurfaceProvider directly (A1/P4). With that
 * provider registered on the Document DraftAwareProjectionRegistration,
 * StaleDraftDetector::resolve reports requiresManualMerge() once a draft is
 * stale (its base behind current with overlapping changed fields) and this
 * command performs the field-by-field merge — appending a DraftConflictResolved
 * the Document aggregate already applies. (The optimistic ConcurrencyException
 * mapped to the 409 envelope stays the conflict surface for the non-stale case.)
 */
final class ResolveDocumentDraftConflictHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentAggregateHydrator $aggregates,
        private readonly DocumentMutationGuard $guard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly DocumentMergeSurfaceProvider $mergeSurface,
    ) {}

    public function handle(ResolveDocumentDraftConflict $command): void
    {
        $actor = $this->guard->authorize('pages');

        $aggregate = $this->aggregates->load($command->documentId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot resolve a draft conflict for missing page document [%s].',
                $command->documentId,
            ));
        }

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                DocumentAggregate::TYPE,
                $command->documentId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $resolution = $this->staleDrafts->resolve(DocumentAggregate::TYPE, $command->documentId);

        if (! $resolution->requiresManualMerge() || $resolution->surface === null) {
            throw new \LogicException(sprintf(
                'Page document [%s] does not require manual stale-draft resolution.',
                $command->documentId,
            ));
        }

        $result = $this->mergeSurface->resolveManual($resolution->surface, $command->fieldSelections);

        $this->events->append(
            $this->guard->stampActor(new DraftConflictResolved(
                aggregateId: $command->documentId,
                releaseId: $resolution->releaseId,
                slug: $result->slug,
                draftPayload: $result->draftPayload,
                rebasedToEventId: $result->rebasedToEventId,
                draftChangedPaths: $result->draftChangedPaths,
                releasedChangedPaths: $result->releasedChangedPaths,
                fieldSelections: $result->fieldSelections,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $aggregate->version(),
        );
    }
}
