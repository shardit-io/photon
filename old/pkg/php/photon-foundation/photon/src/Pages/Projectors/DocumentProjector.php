<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Projectors;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentDraftDiscarded;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Events\DocumentLivePromoted;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\Pages\Events\DocumentPublished;
use Init\Photon\Pages\Events\DocumentStateRestored;
use Init\Photon\Pages\Models\DocumentBranchDraft;
use Init\Photon\Pages\Support\DocumentBranchDraftStore;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\ReferenceProjector;

final class DocumentProjector extends AsyncProjector
{
    private const TOKEN_TABLE = 'photon_page_read_your_writes_tokens';

    private const DOCUMENT_FALLBACK_TABLE = 'photon_page_read_your_writes_document_fallbacks';

    public function __construct(
        private readonly ProjectorContext $projectorContext,
    ) {}

    protected function applyDocumentCreated(DocumentCreated $event): void
    {
        $timestamp = $this->timestamp();
        $payload = $event->documentPayload;

        DocumentView::query()->updateOrCreate(
            ['id' => $this->aggregateId()],
            [
                'page_key' => $event->pageKey,
                'route' => $this->routeColumn($event->pageKey, $payload),
                'name' => $this->defaultName($payload),
                'document_payload' => $payload,
                // Back-compat: default-workspace pages publish immediately, so the
                // created metadata is the live (current) payload and status=published.
                'current_payload' => $payload,
                'status' => Document::STATUS_PUBLISHED,
                'body_ref_id' => null,
                'body_aggregate_id' => null,
                'aggregate_version' => $this->aggregateVersion(),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );

        $this->projectReadYourWritesToken(
            $event->eventId,
            PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
            $this->aggregateId(),
            (string) ($payload['route'] ?? '/'),
        );
    }

    protected function applyDocumentMetadataUpdated(DocumentMetadataUpdated $event): void
    {
        $timestamp = $this->timestamp();
        $payload = $event->documentPayload;
        $pageKey = (string) (DocumentView::query()->whereKey($this->aggregateId())->value('page_key') ?? '');

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'route' => $this->routeColumn($pageKey, $payload),
            'name' => $this->defaultName($payload),
            'document_payload' => $payload,
            // Default-workspace metadata edits are immediate/live edits — keep the
            // published surface (current_payload) in lockstep.
            'current_payload' => $payload,
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);

        $this->projectReadYourWritesToken(
            $event->eventId,
            PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
            $this->aggregateId(),
            (string) ($payload['route'] ?? '/'),
        );
    }

    protected function applyDocumentDraftSaved(DocumentDraftSaved $event): void
    {
        if ($event->scopeId !== null) {
            // Branch-scoped profile drafts live in their own per-(document, branch)
            // projection — a single DocumentView.draft_payload column cannot hold N
            // divergent branch copies. The default workspace's null scope falls
            // through to the live draft surface below.
            $this->projectBranchDraft($event);

            return;
        }

        $timestamp = $this->timestamp();
        $payload = $event->documentPayload;

        $view = DocumentView::query()->find($this->aggregateId());
        $currentPayload = is_array($view?->current_payload) ? $view->current_payload : null;
        $existingDraftBase = is_string($view?->draft_base_event_id) ? $view->draft_base_event_id : null;
        $currentBodyDescriptor = is_array($view?->current_body_descriptor) ? $view->current_body_descriptor : null;

        // A1/P5 — mirror the aggregate (Document::applyDocumentDraftSaved): when the
        // draft carries a DISTINCT draft body aggregate, pin draft_body_descriptor to
        // it ({reference_id: current ref, body_aggregate_id: the draft aggregate})
        // instead of copying the published descriptor, so on publish
        // promoteToPublished moves current_body_descriptor in lockstep with the
        // DocumentBodyRebound that re-points body_ref. isset() tolerates events
        // serialized before the field existed. Null (today's only value) copies
        // current — byte-identical to before.
        $draftBodyAggregateId = isset($event->draftBodyAggregateId) ? $event->draftBodyAggregateId : null;
        $draftBodyDescriptor = $draftBodyAggregateId !== null && $currentBodyDescriptor !== null
            ? ['reference_id' => (string) ($currentBodyDescriptor['reference_id'] ?? ''), 'body_aggregate_id' => $draftBodyAggregateId]
            : $currentBodyDescriptor;

        $attributes = [
            'draft_payload' => $payload,
            'draft_aggregate_version' => $this->aggregateVersion(),
            'draft_body_descriptor' => $draftBodyDescriptor,
            'updated_at' => $timestamp,
        ];

        if ($currentPayload === null) {
            // First draft on a never-published document — it is the working copy.
            $attributes['status'] = Document::STATUS_DRAFT;
            $attributes['aggregate_version'] = $this->aggregateVersion();
        } elseif ($existingDraftBase === null) {
            // Draft opened after a publish — pin its base to the last published head and clear any prior stale flag.
            $attributes['draft_base_event_id'] = $this->latestPublishedEventId($this->aggregateId());
            $attributes['draft_stale_since'] = null;
        }

        DocumentView::query()->whereKey($this->aggregateId())->update($attributes);
    }

    private function latestPublishedEventId(string $documentId): ?string
    {
        $eventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Document::TYPE)
            ->where('aggregate_id', $documentId)
            ->whereNull('release_id')
            ->whereIn('event_type', [DocumentLivePromoted::class, DocumentPublished::class])
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->value('event_id');

        return $eventId === null ? null : (string) $eventId;
    }

    protected function applyDocumentPublished(DocumentPublished $event): void
    {
        if ($event->scopeId !== null) {
            // Branch-scoped publish: promote the per-branch draft to that branch's
            // published surface (DocumentBranchDraft), NEVER the live DocumentView.
            $this->promoteBranchDraft($event);

            return;
        }

        $this->promoteToPublished($event->documentPayload);
    }

    protected function applyDocumentLivePromoted(DocumentLivePromoted $event): void
    {
        $this->promoteReleaseToLive($event);
    }

    protected function applyDocumentDraftDiscarded(DocumentDraftDiscarded $event): void
    {
        if ($event->scopeId !== null) {
            $this->forgetBranchDraft((string) $event->scopeId);

            return;
        }

        $timestamp = $this->timestamp();

        $view = DocumentView::query()->find($this->aggregateId());
        $currentPayload = is_array($view?->current_payload) ? $view->current_payload : null;

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'draft_payload' => null,
            'draft_aggregate_version' => null,
            'draft_base_event_id' => null,
            'draft_stale_since' => null,
            'draft_body_descriptor' => null,
            'status' => $currentPayload === null
                ? Document::STATUS_DRAFT
                : $view->status,
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);
    }

    protected function applyDocumentStateRestored(DocumentStateRestored $event): void
    {
        $timestamp = $this->timestamp();
        $snapshot = $event->snapshot;

        $documentPayload = is_array($snapshot['document_payload'] ?? null) ? $snapshot['document_payload'] : [];
        $currentPayload = is_array($snapshot['current_payload'] ?? null) ? $snapshot['current_payload'] : null;
        $draftPayload = is_array($snapshot['draft_payload'] ?? null) ? $snapshot['draft_payload'] : null;

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'document_payload' => $documentPayload,
            'current_payload' => $currentPayload,
            'draft_payload' => $draftPayload,
            'draft_aggregate_version' => isset($snapshot['draft_aggregate_version'])
                ? (int) $snapshot['draft_aggregate_version']
                : null,
            'draft_base_event_id' => isset($snapshot['draft_base_event_id'])
                ? (string) $snapshot['draft_base_event_id']
                : null,
            'draft_stale_since' => $snapshot['draft_stale_since'] ?? null,
            'current_body_descriptor' => is_array($snapshot['current_body_descriptor'] ?? null)
                ? $snapshot['current_body_descriptor']
                : null,
            'draft_body_descriptor' => is_array($snapshot['draft_body_descriptor'] ?? null)
                ? $snapshot['draft_body_descriptor']
                : null,
            'status' => (string) ($snapshot['status'] ?? Document::STATUS_PUBLISHED),
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function promoteToPublished(array $payload): void
    {
        $timestamp = $this->timestamp();

        $view = DocumentView::query()->find($this->aggregateId());
        $draftBodyDescriptor = is_array($view?->draft_body_descriptor) ? $view->draft_body_descriptor : null;
        $currentBodyDescriptor = $draftBodyDescriptor
            ?? (is_array($view?->current_body_descriptor) ? $view->current_body_descriptor : null);

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'document_payload' => $payload,
            'current_payload' => $payload,
            'current_body_descriptor' => $currentBodyDescriptor,
            'draft_payload' => null,
            'draft_aggregate_version' => null,
            'draft_base_event_id' => null,
            'draft_stale_since' => null,
            'draft_body_descriptor' => null,
            'status' => Document::STATUS_PUBLISHED,
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * Project a release promote onto the LIVE published surface.
     *
     * A1/P4 — unlike promoteToPublished (a local draft publish, which clears the
     * draft and promotes the draft body), a release promote advances ONLY the
     * current/published payload + route/name and leaves the local draft columns
     * and the body descriptors untouched. The preserved draft is what
     * StaleDraftDetector::markReleaseImpact then marks stale (it runs AFTER the
     * publish drivers in ReleasePublisher). Mirrors Publication's
     * PublicationLivePromoted projection, which keeps draft_payload while only
     * advancing current_payload.
     */
    private function promoteReleaseToLive(DocumentLivePromoted $event): void
    {
        $timestamp = $this->timestamp();
        $payload = $event->documentPayload;
        $pageKey = (string) (DocumentView::query()->whereKey($this->aggregateId())->value('page_key') ?? '');

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'route' => $this->routeColumn($pageKey, $payload),
            'name' => $this->defaultName($payload),
            'document_payload' => $payload,
            'current_payload' => $payload,
            'status' => Document::STATUS_PUBLISHED,
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);

        $this->projectReadYourWritesToken(
            $event->eventId,
            PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
            $this->aggregateId(),
            (string) ($payload['route'] ?? '/'),
        );
    }

    protected function applyDocumentBodyLinked(DocumentBodyLinked $event): void
    {
        $this->projectBodyReference($event->referenceId, $event->bodyAggregateId);
        $this->projectDocumentSurfaceToken($event->eventId);
    }

    protected function applyDocumentBodyRebound(DocumentBodyRebound $event): void
    {
        $this->projectBodyReference($event->referenceId, $event->bodyAggregateId);
        $this->projectDocumentSurfaceToken($event->eventId);
    }

    protected function applyDocumentBodyProvisioned(DocumentBodyProvisioned $event): void
    {
        $timestamp = $this->timestamp();

        DocumentBodyView::query()->updateOrCreate(
            ['id' => $this->aggregateId()],
            [
                'locale_snapshots' => [],
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    protected function applyDocumentBodyApplied(DocumentBodyApplied $event): void
    {
        $timestamp = $this->timestamp();
        $view = DocumentBodyView::query()->firstOrNew(['id' => $this->aggregateId()]);
        $existingSnapshots = $view->getAttribute('locale_snapshots');
        $snapshots = is_array($existingSnapshots) ? $existingSnapshots : [];
        $snapshots[$event->locale()] = $event->descriptor()->toArray();
        $createdAt = $view->exists ? $view->getAttribute('created_at') : $timestamp;

        $view->forceFill([
            'locale_snapshots' => $snapshots,
            'created_at' => $createdAt,
            'updated_at' => $timestamp,
        ])->save();

        $documentRoute = DocumentView::query()
            ->where('body_aggregate_id', $this->aggregateId())
            ->value('route');

        if (is_string($documentRoute) && trim($documentRoute) !== '') {
            $this->projectReadYourWritesToken(
                $event->eventId,
                PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE,
                $this->aggregateId(),
                $documentRoute,
            );
        }
    }

    /**
     * Upsert a branch-scoped draft into the per-(document, branch) projection.
     * Profile-workspace working state; the published surface stays on the live
     * DocumentView. Idempotent on (document_id, scope_id) so replay is safe.
     */
    private function projectBranchDraft(DocumentDraftSaved $event): void
    {
        $timestamp = $this->timestamp();
        $documentId = $this->aggregateId();
        $scopeId = (string) $event->scopeId;
        [$profileId, $branchName] = DocumentBranchDraftStore::parseScope($scopeId);

        $draft = DocumentBranchDraft::query()->firstOrNew([
            'document_id' => $documentId,
            'scope_id' => $scopeId,
        ]);

        $existingCreatedAt = $draft->exists ? $draft->getAttribute('created_at') : $timestamp;

        $draft->fill([
            'profile_id' => $profileId,
            'branch_name' => $branchName,
            'draft_payload' => $event->documentPayload,
            'draft_aggregate_version' => $this->aggregateVersion(),
            // P3b pins this to the published head the branch draft was opened
            // against; until the branch save path is wired it stays as-is (null
            // on a fresh row).
            'draft_base_event_id' => $draft->getAttribute('draft_base_event_id'),
            'draft_stale_since' => null,
            // A1/P4-profile Slice 3 — branch-scoped draft BODY. When the scoped
            // save provisioned a distinct per-branch DocumentBody (the event carries
            // its id), pin the branch draft body descriptor to it; a metadata-only
            // save (no body id) KEEPS the prior descriptor so it is not orphaned.
            // This points at a PER-BRANCH body aggregate, NOT the shadow's shared
            // body_ref — the serve resolves it by body_aggregate_id, never by
            // rebinding the reference (which would leak onto the live serve).
            'draft_body_descriptor' => $this->branchDraftBodyDescriptor($event, $draft),
            'status' => Document::STATUS_DRAFT,
            'created_at' => $existingCreatedAt,
            'updated_at' => $timestamp,
        ])->save();

        $this->syncLiveAggregateVersion($documentId, $timestamp);
    }

    /**
     * The branch draft body descriptor for a scoped DocumentDraftSaved: a fresh
     * descriptor pinned to the event's distinct per-branch body aggregate when one
     * was provisioned, else the row's existing descriptor (a metadata-only save
     * must not drop/orphan the branch body). `isset()` tolerates events serialized
     * before the field existed.
     *
     * @return array<string, mixed>|null
     */
    private function branchDraftBodyDescriptor(DocumentDraftSaved $event, DocumentBranchDraft $draft): ?array
    {
        $bodyAggregateId = isset($event->draftBodyAggregateId) ? $event->draftBodyAggregateId : null;

        if ($bodyAggregateId !== null && trim($bodyAggregateId) !== '') {
            return ['body_aggregate_id' => $bodyAggregateId];
        }

        $existing = $draft->getAttribute('draft_body_descriptor');

        return is_array($existing) ? $existing : null;
    }

    /**
     * Promote a branch's working draft to that branch's PUBLISHED surface
     * (A1/P4-profile Slice 2). The published payload rides the scoped
     * DocumentPublished event; this moves it into published_* and clears the
     * draft_* columns of the same (document, branch) row — the live default
     * DocumentView is NEVER touched. Idempotent on replay (firstOrNew on the
     * unique (document_id, scope_id)). The branch is still served from the
     * profile tree until the P3c serve switch, so this is dormant ES bookkeeping.
     */
    private function promoteBranchDraft(DocumentPublished $event): void
    {
        $timestamp = $this->timestamp();
        $documentId = $this->aggregateId();
        $scopeId = (string) $event->scopeId;
        [$profileId, $branchName] = DocumentBranchDraftStore::parseScope($scopeId);

        $draft = DocumentBranchDraft::query()->firstOrNew([
            'document_id' => $documentId,
            'scope_id' => $scopeId,
        ]);

        $existingCreatedAt = $draft->exists ? $draft->getAttribute('created_at') : $timestamp;

        // Slice 3 — promote the branch draft BODY descriptor to the published one
        // (the page body is content-addressed, so this is a descriptor move, not a
        // blob copy). A metadata-only branch (no draft body) keeps published body
        // null. Captured BEFORE the fill clears the draft column.
        $existingDraftBody = $draft->getAttribute('draft_body_descriptor');
        $promotedBody = is_array($existingDraftBody) ? $existingDraftBody : null;

        $draft->fill([
            'profile_id' => $profileId,
            'branch_name' => $branchName,
            'published_payload' => $event->documentPayload,
            'published_aggregate_version' => $this->aggregateVersion(),
            'published_at' => $timestamp,
            'published_body_descriptor' => $promotedBody,
            // The draft has been promoted — clear the working-copy columns.
            'draft_payload' => null,
            'draft_aggregate_version' => null,
            'draft_base_event_id' => null,
            'draft_stale_since' => null,
            'draft_body_descriptor' => null,
            'status' => Document::STATUS_PUBLISHED,
            'created_at' => $existingCreatedAt,
            'updated_at' => $timestamp,
        ])->save();

        $this->syncLiveAggregateVersion($documentId, $timestamp);
    }

    private function forgetBranchDraft(string $scopeId): void
    {
        $documentId = $this->aggregateId();
        $timestamp = $this->timestamp();

        $draft = DocumentBranchDraft::query()
            ->where('document_id', $documentId)
            ->where('scope_id', $scopeId)
            ->first();

        if ($draft !== null) {
            if ($draft->getAttribute('published_payload') !== null) {
                // The branch has a published surface — discarding the working draft
                // leaves the published page intact (clear only the draft columns).
                $draft->fill([
                    'draft_payload' => null,
                    'draft_aggregate_version' => null,
                    'draft_base_event_id' => null,
                    'draft_stale_since' => null,
                    'draft_body_descriptor' => null,
                    'status' => Document::STATUS_PUBLISHED,
                    'updated_at' => $timestamp,
                ])->save();
            } else {
                // Never published on this branch — discarding the only draft drops the row.
                $draft->delete();
            }
        }

        $this->syncLiveAggregateVersion($documentId, $timestamp);
    }

    /**
     * A scoped (branch) draft event rides the LIVE aggregate stream and bumps its
     * version, but it does NOT touch the live current/draft surface. Keep
     * DocumentView.aggregate_version in sync so the studio baseline's
     * expectedAggregateVersion stays current — otherwise the next scoped command
     * would 409 against a stale (pre-event) version. The payload columns are left
     * alone (the draft lives in the per-branch projection).
     */
    private function syncLiveAggregateVersion(string $documentId, string $timestamp): void
    {
        DocumentView::query()->whereKey($documentId)->update([
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);
    }

    private function projectBodyReference(string $referenceId, string $bodyAggregateId): void
    {
        $timestamp = $this->timestamp();

        DocumentView::query()->whereKey($this->aggregateId())->update([
            'body_ref_id' => $referenceId,
            'body_aggregate_id' => $bodyAggregateId,
            'aggregate_version' => $this->aggregateVersion(),
            'updated_at' => $timestamp,
        ]);

        $binding = Binding::live();

        DB::table(ReferenceProjector::TABLE)->updateOrInsert(
            ['reference_id' => $referenceId],
            [
                'source_aggregate_type' => Document::TYPE,
                'source_aggregate_id' => $this->aggregateId(),
                'target_aggregate_type' => DocumentBody::TYPE,
                'target_aggregate_id' => $bodyAggregateId,
                'binding_kind' => $binding->kind->value,
                'pinned_aggregate_version' => null,
                'pinned_time' => null,
                'metadata' => json_encode($binding->metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    private function projectDocumentSurfaceToken(string $eventId): void
    {
        $route = DocumentView::query()
            ->whereKey($this->aggregateId())
            ->value('route');

        if (! is_string($route) || trim($route) === '') {
            return;
        }

        $this->projectReadYourWritesToken(
            $eventId,
            PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
            $this->aggregateId(),
            $route,
        );
    }

    private function projectReadYourWritesToken(
        string $eventId,
        string $surface,
        string $targetAggregateId,
        ?string $route,
    ): void {
        $timestamp = $this->timestamp();
        $normalizedRoute = $this->normalizePath($route);

        DB::table(self::TOKEN_TABLE)->updateOrInsert(
            ['event_id' => $eventId],
            [
                'surface' => $surface,
                'target_aggregate_id' => $targetAggregateId,
                'route' => $normalizedRoute,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        );

        if ($surface === PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE && $normalizedRoute !== null) {
            DB::table(self::DOCUMENT_FALLBACK_TABLE)->updateOrInsert(
                ['event_id' => $eventId],
                [
                    'target_aggregate_id' => $targetAggregateId,
                    'route' => $normalizedRoute,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ],
            );
        }
    }

    /**
     * Unique value for the DocumentView.route column.
     *
     * Profile shadow documents (page_key prefixed `profile:`) mirror pages whose
     * real routes are shared across profiles and would collide on the unique
     * route column. The shadow row is an editing/history projection, not the
     * public routing table, so its already-unique namespaced page_key doubles as
     * the route token; the real route stays in document_payload. Default-workspace
     * pages keep their real route unchanged.
     *
     * @param  array<string, mixed>  $payload
     */
    private function routeColumn(string $pageKey, array $payload): string
    {
        if (ProfileShadowDocument::isShadowPageKey($pageKey)) {
            return $pageKey;
        }

        return (string) ($payload['route'] ?? '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function defaultName(array $payload): string
    {
        $name = $payload['name'] ?? null;

        if (is_string($name) && trim($name) !== '') {
            return trim($name);
        }

        if (is_array($name) && ($name['__wbLocalizedValue'] ?? false) === true) {
            $values = $name['values'] ?? [];

            if (is_array($values)) {
                foreach ($values as $value) {
                    if (is_string($value) && trim($value) !== '') {
                        return trim($value);
                    }
                }
            }
        }

        return 'Untitled page';
    }

    private function aggregateId(): string
    {
        $dispatch = $this->projectorContext->currentDispatch()
            ?? throw new \LogicException('DocumentProjector requires a dispatch context.');

        return $dispatch->aggregateId;
    }

    private function aggregateVersion(): int
    {
        $dispatch = $this->projectorContext->currentDispatch()
            ?? throw new \LogicException('DocumentProjector requires a dispatch context.');

        return $dispatch->aggregateVersion;
    }

    private function timestamp(): string
    {
        $dispatch = $this->projectorContext->currentDispatch();
        $recordedAt = $dispatch === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : $dispatch->recordedAt;

        return $recordedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function normalizePath(?string $path): string
    {
        $normalized = trim((string) $path);

        if ($normalized === '' || $normalized === '/') {
            return '/';
        }

        $normalized = '/'.ltrim($normalized, '/');

        return rtrim($normalized, '/') ?: '/';
    }
}
