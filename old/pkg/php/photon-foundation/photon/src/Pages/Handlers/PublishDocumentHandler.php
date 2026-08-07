<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentPublished;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\DocumentMutationGuard;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;

/**
 * Promotes the current server draft of an event-sourced page to the published
 * surface.
 *
 * Mirrors Init\Publication\Handlers\PublishPublicationHandler. Reuses the
 * existing Document aggregate / EventStore / StaleDraftDetector verbatim; the
 * projector's DocumentPublished apply moves draft_payload/draft_body_descriptor
 * onto the live surface and clears the draft.
 */
final class PublishDocumentHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentAggregateHydrator $aggregates,
        private readonly DocumentMutationGuard $guard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly DocumentBranchDraftStore $branchDrafts,
    ) {}

    public function handle(PublishDocument $command): void
    {
        $actor = $this->guard->authorize('pages');

        $aggregate = $this->aggregates->load($command->documentId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish missing page document [%s].',
                $command->documentId,
            ));
        }

        // A1/P4-profile Slice 2 — a BRANCH-scoped publish promotes the per-branch
        // draft (photon_document_branch_drafts) to that branch's published surface,
        // leaving the live default DocumentView untouched. The aggregate's
        // in-memory draft is shared across branches (P3a single-stream limit), so
        // the per-branch projection — not aggregate->draftPayload() — is the
        // source of truth for what this branch publishes.
        if ($command->scopeId !== null) {
            $this->publishBranchDraft($command, $actor, $aggregate);

            return;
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

        if ($resolution->requiresManualMerge()) {
            throw new StaleDraftMergeRequiredException($resolution);
        }

        $payload = $aggregate->draftPayload() ?? $aggregate->currentPayload();

        if ($payload === null) {
            throw new \LogicException(sprintf(
                'Cannot publish page document [%s] without a draft or current payload.',
                $command->documentId,
            ));
        }

        $this->events->append(
            $this->guard->stampActor(new DocumentPublished(
                documentId: $command->documentId,
                documentPayload: $payload,
                scopeId: $command->scopeId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $aggregate->version(),
        );

        $this->maybeReboundDraftBody($command->documentId, $aggregate, $actor);
    }

    /**
     * Promote a profile-branch page's staged draft to that branch's published
     * surface (A1/P4-profile Slice 2).
     *
     * The branch draft lives in photon_document_branch_drafts (Slice 1). This
     * appends a SCOPED DocumentPublished carrying the branch draft's payload: the
     * projector routes it to DocumentProjector::promoteBranchDraft (published_* on
     * the per-branch row, draft cleared) and the aggregate treats it as a
     * version-advancing marker (the canonical default surface is untouched). The
     * append rides the LIVE stream version (scoped events share it) and writes no
     * tree node, so there is no redis/barrier deadlock. Branch staleness/merge is
     * a later slice (StaleDraftDetector reads the live DocumentView, not the
     * per-branch projection), so there is no stale-draft gate here.
     */
    private function publishBranchDraft(PublishDocument $command, string $actor, DocumentAggregate $aggregate): void
    {
        $scopeId = (string) $command->scopeId;
        $branchDraft = $this->branchDrafts->find($command->documentId, $scopeId);
        $payload = is_array($branchDraft?->draft_payload) ? $branchDraft->draft_payload : null;

        if ($payload === null) {
            // Nothing staged on this branch — a clean 409 (the studio hides Publish
            // unless metadataBaseline.hasServerDraft reports a branch draft).
            abort(409, sprintf(
                'Page document [%s] has no branch draft to publish on scope [%s].',
                $command->documentId,
                $scopeId,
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

        $this->events->append(
            $this->guard->stampActor(new DocumentPublished(
                documentId: $command->documentId,
                documentPayload: $payload,
                scopeId: $scopeId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $aggregate->version(),
        );
    }

    /**
     * A1/P5 — when the published draft pointed at a DISTINCT draft body aggregate,
     * re-point body_ref at it so the published body becomes the draft's body. The
     * DocumentPublished apply already promotes draft_body_descriptor ->
     * current_body_descriptor, but the SERVE path resolves the body via
     * DocumentView.body_ref_id (the Reference target), not the descriptor — so the
     * served body only moves when this DocumentBodyRebound re-targets the reference.
     * Flag-gated and a strict no-op unless a draft body aggregate exists (no caller
     * provisions one today), so with the flag off — or with no distinct draft body —
     * publish is byte-identical to before (no extra event).
     */
    private function maybeReboundDraftBody(string $documentId, DocumentAggregate $aggregate, string $actor): void
    {
        if (! (bool) config('photon.es_draft_body', false)) {
            return;
        }

        // Read from the aggregate as loaded BEFORE the publish append (its in-memory
        // state still carries the draft descriptor; the just-appended DocumentPublished
        // is not replayed onto this instance).
        $draft = $aggregate->draftBodyDescriptor();
        $current = $aggregate->currentBodyDescriptor();

        $draftAggregateId = is_array($draft) && is_string($draft['body_aggregate_id'] ?? null) ? $draft['body_aggregate_id'] : null;
        $referenceId = is_array($draft) && is_string($draft['reference_id'] ?? null) ? $draft['reference_id'] : null;
        $currentAggregateId = is_array($current) && is_string($current['body_aggregate_id'] ?? null) ? $current['body_aggregate_id'] : null;

        if ($draftAggregateId === null || trim($draftAggregateId) === ''
            || $referenceId === null || trim($referenceId) === ''
            || $draftAggregateId === $currentAggregateId) {
            return;
        }

        // The DocumentPublished append above bumped the stored version to
        // version()+1; this rebound lands immediately after it (version()+2).
        $this->events->append(
            $this->guard->stampActor(new DocumentBodyRebound(
                referenceId: $referenceId,
                bodyAggregateId: $draftAggregateId,
            ), $actor),
            DocumentAggregate::TYPE,
            $documentId,
            $aggregate->version() + 1,
        );
    }
}
