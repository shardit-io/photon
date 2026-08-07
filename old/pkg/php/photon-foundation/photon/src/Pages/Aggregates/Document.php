<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Aggregates;

use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentDraftDiscarded;
use Init\Photon\Pages\Events\DocumentDraftSaved;
use Init\Photon\Pages\Events\DocumentLivePromoted;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\Pages\Events\DocumentPublished;
use Init\Photon\Pages\Events\DocumentStateRestored;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\SnapshotCapable;

final class Document extends Page implements InspectableAggregateState, SnapshotCapable
{
    public const TYPE = 'document';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    private ?string $documentId = null;

    /**
     * @var array<string, mixed>
     */
    private array $documentPayload = [];

    private ?Reference $bodyRef = null;

    private bool $exists = false;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $currentPayload = null;

    private int $currentAggregateVersion = 0;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $draftPayload = null;

    private ?int $draftAggregateVersion = null;

    private ?string $draftBaseEventId = null;

    private ?string $draftStaleSince = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $releasePayload = null;

    private ?int $releaseAggregateVersion = null;

    private string $status = self::STATUS_PUBLISHED;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $currentBodyDescriptor = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $draftBodyDescriptor = null;

    private ?string $lastPublishedEventId = null;

    public static function rehydrate(HydratedStream $stream): self
    {
        $aggregate = $stream->snapshot === null
            ? new self
            : self::fromSnapshotPayload($stream->snapshot->payload, $stream->snapshot->schemaVersion);

        foreach ($stream->events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    /**
     * @return array<string, mixed>
     */
    public function documentPayload(): array
    {
        return $this->documentPayload;
    }

    public function bodyRef(): ?Reference
    {
        return $this->bodyRef;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentPayload(): ?array
    {
        return $this->currentPayload;
    }

    public function currentAggregateVersion(): int
    {
        return $this->currentAggregateVersion;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function draftPayload(): ?array
    {
        return $this->draftPayload;
    }

    public function draftAggregateVersion(): ?int
    {
        return $this->draftAggregateVersion;
    }

    public function draftBaseEventId(): ?string
    {
        return $this->draftBaseEventId;
    }

    public function draftStaleSince(): ?string
    {
        return $this->draftStaleSince;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function releasePayload(): ?array
    {
        return $this->releasePayload;
    }

    public function releaseAggregateVersion(): ?int
    {
        return $this->releaseAggregateVersion;
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentBodyDescriptor(): ?array
    {
        return $this->currentBodyDescriptor;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function draftBodyDescriptor(): ?array
    {
        return $this->draftBodyDescriptor;
    }

    /**
     * The body aggregate id of a DISTINCT draft body — i.e. a draft that points
     * at its own DocumentBody aggregate, separate from the published one — or null
     * when the draft body is the current published body (or there is no draft).
     * A1/P5/P3c: the unit a discard / metadata-only re-save abandons, so the body
     * blob can be reclaimed once it is no longer the draft.
     */
    public function distinctDraftBodyAggregateId(): ?string
    {
        $draftAggregateId = is_array($this->draftBodyDescriptor) && is_string($this->draftBodyDescriptor['body_aggregate_id'] ?? null)
            ? $this->draftBodyDescriptor['body_aggregate_id']
            : null;
        $currentAggregateId = is_array($this->currentBodyDescriptor) && is_string($this->currentBodyDescriptor['body_aggregate_id'] ?? null)
            ? $this->currentBodyDescriptor['body_aggregate_id']
            : null;

        return $draftAggregateId !== null && trim($draftAggregateId) !== '' && $draftAggregateId !== $currentAggregateId
            ? $draftAggregateId
            : null;
    }

    public function lastPublishedEventId(): ?string
    {
        return $this->lastPublishedEventId;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'document_id' => $this->documentId,
            'document_payload' => $this->documentPayload,
            'current_payload' => $this->currentPayload,
            'draft_payload' => $this->draftPayload,
            'current_aggregate_version' => $this->currentAggregateVersion,
            'draft_aggregate_version' => $this->draftAggregateVersion,
            'draft_base_event_id' => $this->draftBaseEventId,
            'draft_stale_since' => $this->draftStaleSince,
            'release_payload' => $this->releasePayload,
            'release_aggregate_version' => $this->releaseAggregateVersion,
            'status' => $this->status,
            'current_body_descriptor' => $this->currentBodyDescriptor,
            'draft_body_descriptor' => $this->draftBodyDescriptor,
            'body_reference' => $this->bodyRef instanceof Reference
                ? [
                    'reference_id' => $this->bodyRef->referenceId,
                    'source_aggregate_type' => $this->bodyRef->sourceAggregateType,
                    'source_aggregate_id' => $this->bodyRef->sourceAggregateId,
                    'target_aggregate_type' => $this->bodyRef->targetAggregateType,
                    'target_aggregate_id' => $this->bodyRef->targetAggregateId,
                    'binding' => $this->bodyRef->binding->toArray(),
                ]
                : null,
        ];
    }

    protected function applyDocumentCreated(DocumentCreated $event): void
    {
        $this->documentId = $event->documentId;
        $this->documentPayload = $event->documentPayload;
        $this->exists = true;

        // Back-compat: default-workspace pages publish immediately on create, so
        // the created metadata seeds the live (current) payload and the document
        // starts in the published state. Branch-scoped server drafts (a later
        // phase) layer drafts on top without changing this baseline.
        $this->currentPayload = $event->documentPayload;
        $this->currentAggregateVersion = $this->version + 1;
        $this->status = self::STATUS_PUBLISHED;
        $this->draftPayload = null;
        $this->draftAggregateVersion = null;
        $this->draftBaseEventId = null;
        $this->draftStaleSince = null;
        $this->draftBodyDescriptor = null;
    }

    protected function applyDocumentMetadataUpdated(DocumentMetadataUpdated $event): void
    {
        $this->documentId = $event->documentId;
        $this->documentPayload = $event->documentPayload;

        // Default-workspace metadata edits are immediate/live edits — keep the
        // current payload in lockstep so the published surface matches.
        $this->currentPayload = $event->documentPayload;
        $this->currentAggregateVersion = $this->version + 1;
    }

    protected function applyDocumentBodyLinked(DocumentBodyLinked $event): void
    {
        $this->bodyRef = $this->makeBodyRef($event->referenceId, $event->bodyAggregateId);
        $this->currentBodyDescriptor = $this->bodyDescriptor($event->referenceId, $event->bodyAggregateId);
    }

    protected function applyDocumentBodyRebound(DocumentBodyRebound $event): void
    {
        $this->bodyRef = $this->makeBodyRef($event->referenceId, $event->bodyAggregateId);
        $this->currentBodyDescriptor = $this->bodyDescriptor($event->referenceId, $event->bodyAggregateId);
    }

    protected function applyDocumentDraftSaved(DocumentDraftSaved $event): void
    {
        $this->documentId = $event->documentId;
        $this->exists = true;

        // A1/P4-profile Slice 2 — a BRANCH-scoped draft lives ENTIRELY in the
        // per-branch projection (DocumentBranchDraft). The aggregate holds only the
        // SINGLE canonical (default-workspace) surface, so a scoped save must NOT
        // touch the shared draft fields — otherwise they leak into the aggregate
        // snapshot and a later DEFAULT publish would promote the wrong branch's
        // payload onto the live surface. Pure version-advancing marker here (the
        // base Aggregate still bumps $version), mirroring applyDocumentPublished.
        // The branch lifecycle reads its draft from the projection, never here.
        if ($event->scopeId !== null) {
            return;
        }

        $this->draftPayload = $event->documentPayload;
        $this->draftAggregateVersion = $this->version + 1;

        if ($this->currentPayload === null) {
            // First draft on a never-published document: it IS the working copy.
            $this->currentAggregateVersion = $this->version + 1;
            $this->status = self::STATUS_DRAFT;
        } elseif ($this->draftBaseEventId === null) {
            // Draft opened after a publish — pin its base to the last published head.
            $this->draftBaseEventId = $this->lastPublishedEventId;
            $this->draftStaleSince = null;
        }

        // A1/P5 — when the draft carries a DISTINCT body aggregate (a real draft
        // body, wired by a later write-side slice), pin the draft body descriptor to
        // it so publish can re-point body_ref at it; otherwise the draft body stays
        // the current published body (the value for every event produced today).
        // isset() tolerates events serialized before this field existed (the typed
        // property stays uninitialized for them) — they read as "no distinct draft".
        $draftBodyAggregateId = isset($event->draftBodyAggregateId) ? $event->draftBodyAggregateId : null;
        $this->draftBodyDescriptor = $draftBodyAggregateId !== null && $this->currentBodyDescriptor !== null
            ? $this->bodyDescriptor((string) ($this->currentBodyDescriptor['reference_id'] ?? ''), $draftBodyAggregateId)
            : $this->currentBodyDescriptor;
    }

    protected function applyDocumentPublished(DocumentPublished $event): void
    {
        $this->documentId = $event->documentId;
        $this->exists = true;

        // A1/P4-profile Slice 2 — a BRANCH-scoped publish promotes the per-branch
        // draft to that branch's published surface in the DocumentBranchDraft
        // projection (the projector handles it). The aggregate holds only the
        // SINGLE canonical (default-workspace) surface, which a branch publish must
        // NOT touch — otherwise a branch publish would clobber current_payload /
        // clear the shared draft / advance the canonical version. So here it is a
        // pure version-advancing marker: the base Aggregate still bumps $version.
        if ($event->scopeId !== null) {
            return;
        }

        $this->documentPayload = $event->documentPayload;
        $this->currentPayload = $event->documentPayload;
        $this->currentAggregateVersion = $this->version + 1;
        $this->status = self::STATUS_PUBLISHED;
        $this->lastPublishedEventId = $event->eventId;

        if ($this->draftBodyDescriptor !== null) {
            $this->currentBodyDescriptor = $this->draftBodyDescriptor;
        }

        $this->clearDraft();
    }

    protected function applyDocumentLivePromoted(DocumentLivePromoted $event): void
    {
        $this->documentId = $event->documentId;
        $this->exists = true;
        $this->documentPayload = $event->documentPayload;
        $this->currentPayload = $event->documentPayload;
        $this->currentAggregateVersion = $this->version + 1;
        $this->status = self::STATUS_PUBLISHED;
        $this->lastPublishedEventId = $event->eventId;

        // A1/P4 — a release promote moves the PUBLISHED (current) surface to the
        // release payload but is deliberately NOT a draft publish: it leaves an
        // independent LOCAL draft untouched. That draft was opened against the
        // prior published head, so after the release lands it is stale and must
        // survive (preserved here, not cleared) so StaleDraftDetector can mark it
        // stale and the user merges it — mirrors Publication's PublicationLivePromoted
        // projection, which keeps draft_payload while only advancing current_payload.
        // Contrast DocumentPublished, which promotes the local draft TO current and
        // clears it. The release carries metadata payload only (release body is a
        // later slice), so the current body descriptor is left as-is — no draft-body
        // promotion (which is what DocumentPublished does via the descriptor + a
        // companion DocumentBodyRebound).
    }

    protected function applyDocumentDraftDiscarded(DocumentDraftDiscarded $event): void
    {
        $this->documentId = $event->documentId;

        // Branch-scoped discard affects only the per-branch projection (mirrors
        // applyDocumentDraftSaved) — a pure version-advancing marker on the
        // aggregate, so it never clears the shared canonical draft.
        if ($event->scopeId !== null) {
            return;
        }

        $this->currentAggregateVersion = $this->version + 1;
        $this->clearDraft();

        if ($this->currentPayload === null) {
            $this->status = self::STATUS_DRAFT;
        }
    }

    protected function applyDocumentStateRestored(DocumentStateRestored $event): void
    {
        $this->documentId = $event->documentId;
        $this->applySnapshotState($this->normalizeSnapshotState(
            $event->snapshot + ['document_id' => $event->documentId],
            self::snapshotSchemaVersion(),
        ));
        $this->currentAggregateVersion = $this->version + 1;
    }

    protected function applyDraftMarkedStale(DraftMarkedStale $event): void
    {
        if ($this->draftPayload === null) {
            return;
        }

        $this->draftStaleSince = $event->staleSince;
    }

    protected function applyDraftRebased(DraftRebased $event): void
    {
        $this->applyResolvedDraft($event->draftPayload, $event->rebasedToEventId);
    }

    protected function applyDraftConflictResolved(DraftConflictResolved $event): void
    {
        $this->applyResolvedDraft($event->draftPayload, $event->rebasedToEventId);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSnapshotPayload(): array
    {
        return [
            'document_id' => $this->documentId,
            'version' => $this->version,
            'exists' => $this->exists,
            'document_payload' => $this->documentPayload,
            'current_payload' => $this->currentPayload,
            'current_aggregate_version' => $this->currentAggregateVersion,
            'draft_payload' => $this->draftPayload,
            'draft_aggregate_version' => $this->draftAggregateVersion,
            'draft_base_event_id' => $this->draftBaseEventId,
            'draft_stale_since' => $this->draftStaleSince,
            'release_payload' => $this->releasePayload,
            'release_aggregate_version' => $this->releaseAggregateVersion,
            'status' => $this->status,
            'current_body_descriptor' => $this->currentBodyDescriptor,
            'draft_body_descriptor' => $this->draftBodyDescriptor,
            'last_published_event_id' => $this->lastPublishedEventId,
            'body_reference' => $this->bodyRef instanceof Reference
                ? [
                    'reference_id' => $this->bodyRef->referenceId,
                    'target_aggregate_id' => $this->bodyRef->targetAggregateId,
                ]
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        $aggregate = new self;
        $aggregate->applySnapshotState($aggregate->normalizeSnapshotState($payload, $schemaVersion));

        return $aggregate;
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }

    private function makeBodyRef(string $referenceId, string $bodyAggregateId): Reference
    {
        return new Reference(
            referenceId: $referenceId,
            sourceAggregateType: self::TYPE,
            sourceAggregateId: $this->documentId ?? '',
            targetAggregateType: DocumentBody::TYPE,
            targetAggregateId: $bodyAggregateId,
            binding: Binding::live(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyDescriptor(string $referenceId, string $bodyAggregateId): array
    {
        return [
            'reference_id' => $referenceId,
            'body_aggregate_id' => $bodyAggregateId,
        ];
    }

    private function clearDraft(): void
    {
        $this->draftPayload = null;
        $this->draftAggregateVersion = null;
        $this->draftBaseEventId = null;
        $this->draftStaleSince = null;
        $this->draftBodyDescriptor = null;
    }

    /**
     * @param  array<string, mixed>  $draftPayload
     */
    private function applyResolvedDraft(array $draftPayload, string $rebasedToEventId): void
    {
        $this->draftPayload = $draftPayload;
        $this->draftAggregateVersion = $this->version + 1;
        $this->draftBaseEventId = $rebasedToEventId;
        $this->draftStaleSince = null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeSnapshotState(array $payload, int $schemaVersion): array
    {
        return [
            'document_id' => isset($payload['document_id']) ? (string) $payload['document_id'] : null,
            'version' => (int) ($payload['version'] ?? 0),
            'exists' => (bool) ($payload['exists'] ?? false),
            'document_payload' => is_array($payload['document_payload'] ?? null) ? $payload['document_payload'] : [],
            'current_payload' => is_array($payload['current_payload'] ?? null) ? $payload['current_payload'] : null,
            'current_aggregate_version' => (int) ($payload['current_aggregate_version'] ?? 0),
            'draft_payload' => is_array($payload['draft_payload'] ?? null) ? $payload['draft_payload'] : null,
            'draft_aggregate_version' => isset($payload['draft_aggregate_version'])
                ? (int) $payload['draft_aggregate_version']
                : null,
            'draft_base_event_id' => isset($payload['draft_base_event_id'])
                ? (string) $payload['draft_base_event_id']
                : null,
            'draft_stale_since' => isset($payload['draft_stale_since'])
                ? (string) $payload['draft_stale_since']
                : null,
            'release_payload' => is_array($payload['release_payload'] ?? null) ? $payload['release_payload'] : null,
            'release_aggregate_version' => isset($payload['release_aggregate_version'])
                ? (int) $payload['release_aggregate_version']
                : null,
            'status' => (string) ($payload['status'] ?? self::STATUS_PUBLISHED),
            'current_body_descriptor' => is_array($payload['current_body_descriptor'] ?? null)
                ? $payload['current_body_descriptor']
                : null,
            'draft_body_descriptor' => is_array($payload['draft_body_descriptor'] ?? null)
                ? $payload['draft_body_descriptor']
                : null,
            'last_published_event_id' => isset($payload['last_published_event_id'])
                ? (string) $payload['last_published_event_id']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySnapshotState(array $payload): void
    {
        $this->documentId = $payload['document_id'] !== null ? (string) $payload['document_id'] : null;
        $this->version = (int) $payload['version'];
        $this->exists = (bool) $payload['exists'];
        $this->documentPayload = is_array($payload['document_payload']) ? $payload['document_payload'] : [];
        $this->currentPayload = is_array($payload['current_payload']) ? $payload['current_payload'] : null;
        $this->currentAggregateVersion = (int) $payload['current_aggregate_version'];
        $this->draftPayload = is_array($payload['draft_payload']) ? $payload['draft_payload'] : null;
        $this->draftAggregateVersion = isset($payload['draft_aggregate_version'])
            ? (int) $payload['draft_aggregate_version']
            : null;
        $this->draftBaseEventId = isset($payload['draft_base_event_id'])
            ? (string) $payload['draft_base_event_id']
            : null;
        $this->draftStaleSince = isset($payload['draft_stale_since'])
            ? (string) $payload['draft_stale_since']
            : null;
        $this->releasePayload = is_array($payload['release_payload']) ? $payload['release_payload'] : null;
        $this->releaseAggregateVersion = isset($payload['release_aggregate_version'])
            ? (int) $payload['release_aggregate_version']
            : null;
        $this->status = (string) $payload['status'];
        $this->currentBodyDescriptor = is_array($payload['current_body_descriptor'])
            ? $payload['current_body_descriptor']
            : null;
        $this->draftBodyDescriptor = is_array($payload['draft_body_descriptor'])
            ? $payload['draft_body_descriptor']
            : null;
        $this->lastPublishedEventId = isset($payload['last_published_event_id'])
            ? (string) $payload['last_published_event_id']
            : null;
    }
}
