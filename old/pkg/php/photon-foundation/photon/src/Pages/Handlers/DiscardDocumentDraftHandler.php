<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodyWriter;
use Init\Photon\Pages\Events\DocumentDraftDiscarded;
use Init\Photon\Pages\Models\DocumentBranchDraft;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\DocumentMutationGuard;
use Init\Photon\VersionedState\EventStore;

/**
 * Discards the current server draft of an event-sourced page.
 *
 * Mirrors Init\Publication\Handlers\DiscardPublicationDraftHandler. The append
 * still enforces optimistic concurrency through expectedAggregateVersion; the
 * projector's DocumentDraftDiscarded apply clears the draft columns and leaves
 * the published surface untouched.
 */
final class DiscardDocumentDraftHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentAggregateHydrator $aggregates,
        private readonly DocumentMutationGuard $guard,
        private readonly DocumentBodyWriter $bodyWriter,
        private readonly DocumentBranchDraftStore $branchDrafts,
    ) {}

    public function handle(DiscardDocumentDraft $command): void
    {
        $actor = $this->guard->authorize('pages');

        $aggregate = $this->aggregates->load($command->documentId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot discard a draft for missing page document [%s].',
                $command->documentId,
            ));
        }

        // A1/P4-profile Slice 2 — a branch-scoped draft lives in the per-branch
        // projection, not the shared aggregate (which a scoped save no longer
        // touches). Gate on the branch row and discard there; the aggregate's
        // draftPayload() is null for the shadow, so the default guard below would
        // wrongly reject every scoped discard.
        if ($command->scopeId !== null) {
            $this->discardBranchDraft($command, $actor);

            return;
        }

        if ($aggregate->draftPayload() === null) {
            throw new \LogicException(sprintf(
                'Page document [%s] does not have a draft to discard.',
                $command->documentId,
            ));
        }

        // The draft body this discard abandons (if it had its own aggregate),
        // captured BEFORE the append clears the draft.
        $abandonedDraftBody = $aggregate->distinctDraftBodyAggregateId();

        $this->events->append(
            $this->guard->stampActor(new DocumentDraftDiscarded(
                documentId: $command->documentId,
                scopeId: $command->scopeId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $command->expectedAggregateVersion,
        );

        // A1/P5/P3c — reclaim the abandoned draft body's blob storage (flag-gated,
        // best-effort, post-commit, recoverable archive). A discarded draft body
        // is referenced nowhere else, so this never touches a live page. The race
        // with a concurrent publish (which would promote this same body to the
        // PUBLISHED body) is structurally impossible: the version-guarded append
        // above throws ConcurrencyException if publish committed first, and
        // DB::afterCommit fires only on a successful commit — so a rolled-back
        // discard never schedules reclamation of a now-live body.
        if ((bool) config('photon.es_draft_body', false) && $abandonedDraftBody !== null) {
            $this->bodyWriter->archiveAbandonedDraftBody($abandonedDraftBody);
        }
    }

    /**
     * Discard a profile-branch page's working draft (A1/P4-profile Slice 2/3).
     *
     * The branch draft is the per-branch projection row, not the shared aggregate
     * draft, so the guard reads the row — a clean 409 when there is nothing to
     * discard (parallel to publishBranchDraft). The scoped DocumentDraftDiscarded
     * routes to DocumentProjector::forgetBranchDraft, which clears only the draft
     * columns and keeps any published surface. Slice 3 — reclaim the per-branch
     * draft BODY this discard abandons (flag-gated, best-effort, post-commit),
     * unless it is also the branch's PUBLISHED body (which must survive a discard).
     */
    private function discardBranchDraft(DiscardDocumentDraft $command, string $actor): void
    {
        $scopeId = (string) $command->scopeId;
        $row = $this->branchDrafts->find($command->documentId, $scopeId);

        if ($row === null || ! is_array($row->draft_payload)) {
            abort(409, sprintf(
                'Page document [%s] has no branch draft to discard on scope [%s].',
                $command->documentId,
                $scopeId,
            ));
        }

        $abandonedDraftBody = $this->abandonedBranchDraftBody($row);

        $this->events->append(
            $this->guard->stampActor(new DocumentDraftDiscarded(
                documentId: $command->documentId,
                scopeId: $scopeId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $command->expectedAggregateVersion,
        );

        if ((bool) config('photon.es_draft_body', false) && $abandonedDraftBody !== null) {
            $this->bodyWriter->archiveAbandonedDraftBody($abandonedDraftBody);
        }
    }

    /**
     * The per-branch draft body aggregate a discard abandons, or null. Reclaim it
     * only when it is distinct from the branch's PUBLISHED body — promoting a draft
     * body to published reuses the SAME aggregate id, so a later draft-then-discard
     * must never delete the live published body. A1/P4-profile Slice 3.
     */
    private function abandonedBranchDraftBody(DocumentBranchDraft $row): ?string
    {
        $draftId = $this->bodyAggregateIdOf($row->draft_body_descriptor);

        if ($draftId === null) {
            return null;
        }

        return $draftId === $this->bodyAggregateIdOf($row->published_body_descriptor) ? null : $draftId;
    }

    /**
     * @param  mixed  $descriptor
     */
    private function bodyAggregateIdOf($descriptor): ?string
    {
        $id = is_array($descriptor) && is_string($descriptor['body_aggregate_id'] ?? null)
            ? trim($descriptor['body_aggregate_id'])
            : '';

        return $id === '' ? null : $id;
    }
}
