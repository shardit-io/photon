<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotRejected;
use Init\Photon\Pages\Crdt\DocumentBodyWriter;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Support\DocumentAggregateHydrator;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\DocumentMutationGuard;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;

/**
 * Records a server-side draft for an event-sourced page in the default
 * workspace.
 *
 * Mirrors Init\Publication\Handlers\SavePublicationDraftHandler for the
 * concurrency / stale-draft control flow and reuses the existing Document
 * infrastructure: DocumentAggregateHydrator (snapshot load) and
 * DocumentMutationGuard (actor stamping through PhotonMutationAccess).
 *
 * A1/P5/P3b — when the command carries a body snapshot AND `es_draft_body` is
 * on, the draft gets its OWN DocumentBody aggregate (distinct from the published
 * one). The whole save runs in the CommandBus transaction, so provisioning the
 * draft body and appending DocumentDraftSaved are atomic: a rejected body rolls
 * back the entire draft (no orphan, no half-wired draft). Publish then re-points
 * body_ref at the draft body via PublishDocumentHandler::maybeReboundDraftBody.
 * With the flag off — or no body snapshot — this is the original metadata-only
 * draft, byte-identical to before (draftBodyAggregateId = null).
 */
final class SaveDocumentDraftHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DocumentAggregateHydrator $aggregates,
        private readonly DocumentMutationGuard $guard,
        private readonly StaleDraftDetector $staleDrafts,
        private readonly DocumentBodyWriter $bodyWriter,
        private readonly ReleaseMutationGuard $releaseGuard,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
        private readonly DocumentBranchDraftStore $branchDrafts,
    ) {}

    public function handle(SaveDocumentDraft $command): void
    {
        $aggregate = $this->aggregates->load($command->documentId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot save a draft for missing page document [%s].',
                $command->documentId,
            ));
        }

        $actor = $this->guard->authorize('pages');

        // A1/A2 — staging a page edit INTO a release (the "add to release" flow):
        // when releaseId is set, the DocumentDraftSaved is appended RELEASE-SCOPED
        // (AppendContext) so the normal DocumentProjector skips it and the
        // ReleaseAwareProjector routes it to DocumentReleasePreviewDriver — the live
        // current_payload + any local draft are untouched. Mirrors
        // SavePublicationDraftHandler's releaseId branch; pages carry WHOLE payloads
        // so there is no field-merge. Body snapshots are out of scope for release
        // staging (release bodies are a later slice) and ignored here.
        if ($command->releaseId !== null) {
            $this->stageIntoRelease($command, $actor, $aggregate);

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

        // A1/P4 — pages now carry a DocumentMergeSurfaceProvider, so resolve()
        // can report a real stale-draft outcome. An overlapping conflict must be
        // resolved manually (the studio surfaces the field merge).
        $resolution = $this->staleDrafts->resolve(DocumentAggregate::TYPE, $command->documentId);

        if ($resolution->requiresManualMerge()) {
            throw new StaleDraftMergeRequiredException($resolution);
        }

        // A DISJOINT stale draft is auto-rebaseable in principle. Pages carry
        // WHOLE-payload drafts (not the field deltas Publication rebases), so a
        // correct auto-rebase needs the submitted-delta reconstruction that lands
        // with the page release-publish driver — the only non-test producer of a
        // page DraftMarkedStale. Until then, fail LOUD rather than silently append
        // a stale whole-payload draft over the published changes (data loss).
        if ($resolution->allowsAutoRebase()) {
            throw new \LogicException(sprintf(
                'Page document [%s] has a rebaseable stale draft; auto-rebase for pages is not wired yet (lands with the release-publish driver).',
                $command->documentId,
            ));
        }

        // The draft body this save REPLACES (if it pointed at its own aggregate),
        // for the DEFAULT workspace only. A scoped (branch) save is a version-marker
        // on the aggregate (P4-profile Slice 2), so $aggregate->distinctDraftBodyAggregateId()
        // would return the DEFAULT workspace's draft body — reclaiming it on a branch
        // save would DELETE the default workspace's live blob (the shadow documentId
        // is shared across scopes). A branch save never abandons a body here anyway:
        // provisionDraftBody REUSES the branch row's body and a metadata-only branch
        // save KEEPS the descriptor, so branch-body reclamation happens only on
        // discard (DiscardDocumentDraftHandler::discardBranchDraft).
        $priorDistinctDraftBody = $command->scopeId === null
            ? $aggregate->distinctDraftBodyAggregateId()
            : null;

        $draftBodyAggregateId = $this->provisionDraftBody($command, $aggregate);

        // A1/P4-profile — a scoped branch draft can omit the document (the studio
        // "Save draft" records the page's CURRENT state as the branch draft); an
        // explicit payload still wins. The default workspace always sends one.
        $payload = $command->documentPayload !== []
            ? $command->documentPayload
            : ($aggregate->currentPayload() ?? $aggregate->documentPayload());

        $this->events->append(
            $this->guard->stampActor(new DocumentDraftSaved(
                documentId: $command->documentId,
                documentPayload: $payload,
                scopeId: $command->scopeId,
                draftBodyAggregateId: $draftBodyAggregateId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $aggregate->version(),
        );

        // A1/P5/P3c — when this save drops a prior DISTINCT draft body (a
        // metadata-only save, or a switch to a different draft body) without
        // reusing it, reclaim its blob storage. Flag-gated and best-effort
        // (post-commit, recoverable archive); a no-op when the draft body is
        // reused ($priorDistinctDraftBody === $draftBodyAggregateId).
        if ((bool) config('photon.es_draft_body', false)
            && $priorDistinctDraftBody !== null
            && $priorDistinctDraftBody !== $draftBodyAggregateId) {
            $this->bodyWriter->archiveAbandonedDraftBody($priorDistinctDraftBody);
        }
    }

    /**
     * Stage the submitted page payload into a release (release-scoped append).
     *
     * The page is added to the release's preview without touching its live
     * surface or local draft; publishing the release later promotes it via the
     * DocumentReleasePublishDriver. Mirrors SavePublicationDraftHandler's release
     * branch: the release must be in draft, an aggregate may sit in at most one
     * release preview at a time, and the release-scoped version (tracked
     * separately from the live stream) is the optimistic-concurrency token.
     */
    private function stageIntoRelease(SaveDocumentDraft $command, string $actor, DocumentAggregate $aggregate): void
    {
        $this->releaseGuard->authorize();

        // Release-scoped bodies are a later slice (the DocumentReleasePublishDriver
        // promotes metadata payload only). Fail loud rather than silently dropping a
        // submitted body snapshot when staging into a release.
        if ($command->bodySnapshot !== null) {
            abort(422, 'Staging a page body into a release is not supported yet; stage metadata only.');
        }

        $release = ReleaseView::query()->find($command->releaseId);

        if (! $release instanceof ReleaseView) {
            abort(404, sprintf('Release [%s] not found.', (string) $command->releaseId));
        }

        // A release accepts staged edits while it is still open — draft OR
        // scheduled (a scheduled release is mutable until it fires). Only
        // cancelled/published releases are closed. This mirrors the EventStore's
        // own assertReleaseAcceptsStagedEvents contract; gating draft-only would
        // wrongly block adding a page to an already-scheduled release.
        $status = (string) $release->getAttribute('status');

        if (in_array($status, [Release::STATUS_CANCELLED, Release::STATUS_PUBLISHED], true)) {
            abort(409, sprintf('Release [%s] is %s and cannot accept staged pages.', (string) $command->releaseId, $status));
        }

        // An aggregate can only be staged in one release preview at a time (the
        // release_payload column holds a single {release_id, payload}).
        $view = DocumentView::query()->find($command->documentId);
        $releasePayload = is_array($view?->release_payload) ? $view->release_payload : null;
        $activePreviewReleaseId = is_string($releasePayload['release_id'] ?? null)
            ? $releasePayload['release_id']
            : null;

        if ($activePreviewReleaseId !== null && $activePreviewReleaseId !== $command->releaseId) {
            throw new \LogicException(sprintf(
                'Page document [%s] is already staged in release [%s]; remove it before staging into another release.',
                $command->documentId,
                $activePreviewReleaseId,
            ));
        }

        // Idempotent one-click: a page ALREADY staged in this release must not be
        // re-staged with its published payload — that would clobber a previously
        // staged EDIT in the release preview. The page is already in the release,
        // so this is a no-op. An explicit document (a deliberate re-stage with new
        // content) still falls through and updates the staged payload.
        if ($activePreviewReleaseId === $command->releaseId && $command->documentPayload === []) {
            return;
        }

        $releaseVersion = $this->releaseVersions->lockAndReadVersion(
            (string) $command->releaseId,
            DocumentAggregate::TYPE,
            $command->documentId,
        );

        if ($releaseVersion !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                DocumentAggregate::TYPE,
                $command->documentId,
                $command->expectedAggregateVersion,
                $releaseVersion,
            );
        }

        // "Add to release" can omit the document — stage the page's CURRENT
        // published payload as-is. An explicit payload (a staged EDIT) wins.
        $payload = $command->documentPayload !== []
            ? $command->documentPayload
            : ($aggregate->currentPayload() ?? $aggregate->documentPayload());

        if ($payload === []) {
            abort(422, sprintf('Page document [%s] has no payload to stage into release [%s].', $command->documentId, (string) $command->releaseId));
        }

        $this->events->append(
            $this->guard->stampActor(new DocumentDraftSaved(
                documentId: $command->documentId,
                documentPayload: $payload,
                scopeId: $command->scopeId,
            ), $actor),
            DocumentAggregate::TYPE,
            $command->documentId,
            $releaseVersion,
            new AppendContext(releaseId: (string) $command->releaseId),
        );
    }

    /**
     * Provision (or reuse) the DISTINCT draft body aggregate the draft points
     * at, returning its id — or null for a metadata-only draft (flag off, no
     * body snapshot, or a page without a published body to draft against).
     */
    private function provisionDraftBody(SaveDocumentDraft $command, DocumentAggregate $aggregate): ?string
    {
        if ($command->bodySnapshot === null || ! (bool) config('photon.es_draft_body', false)) {
            return null;
        }

        $current = $aggregate->currentBodyDescriptor();
        $currentReferenceId = is_array($current) && is_string($current['reference_id'] ?? null)
            ? trim($current['reference_id'])
            : '';

        // A draft body is only meaningful when a published body reference exists
        // to re-point on publish. Refuse rather than silently orphaning the
        // snapshot on a body-less page. A domain exception (not a bare
        // LogicException) so the studio controller maps it to a 422, matching the
        // sibling immediate-save writer — never a 500. Defensive: CreateDocument
        // always seeds a body reference, so this is unreachable for normally
        // created pages, but the guard keeps a future body-less document type safe.
        if ($currentReferenceId === '') {
            throw DocumentBodySnapshotRejected::missingPublishedBody($command->documentId);
        }

        // Reuse the draft's existing DISTINCT body aggregate across successive
        // draft saves (the writer dedups identical content), so re-editing a
        // draft does not mint a fresh orphan every time. Only the FIRST draft
        // body mints a new aggregate. A branch-scoped draft reuses from the
        // per-branch projection (the aggregate holds no branch state — P4-profile
        // Slice 2); the default workspace reuses from the aggregate.
        $reuseId = $command->scopeId !== null
            ? $this->branchDraftBodyAggregateId($command->documentId, (string) $command->scopeId)
            : $aggregate->distinctDraftBodyAggregateId();

        $draftBodyAggregateId = $reuseId ?? (string) Str::uuid7();

        $this->bodyWriter->append($command->documentId, $draftBodyAggregateId, $command->bodySnapshot);

        return $draftBodyAggregateId;
    }

    /**
     * The per-branch draft body aggregate id already pinned on the branch row (for
     * reuse across successive scoped saves), or null for the first branch draft
     * body. A1/P4-profile Slice 3.
     */
    private function branchDraftBodyAggregateId(string $documentId, string $scopeId): ?string
    {
        $descriptor = $this->branchDrafts->find($documentId, $scopeId)?->draft_body_descriptor;
        $id = is_array($descriptor) && is_string($descriptor['body_aggregate_id'] ?? null)
            ? trim($descriptor['body_aggregate_id'])
            : '';

        return $id === '' ? null : $id;
    }
}
