<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Http\Studio;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Pages\Aggregates\Document as DocumentAggregate;
use Init\Photon\Pages\Commands\DiscardDocumentDraft;
use Init\Photon\Pages\Commands\PublishDocument;
use Init\Photon\Pages\Commands\ResolveDocumentDraftConflict;
use Init\Photon\Pages\Commands\SaveDocumentDraft;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotRejected;
use Init\Photon\Pages\Crdt\YDocSnapshotter;
use Init\Photon\Pages\Support\DocumentEventQuery;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Page draft -> publish -> discard -> conflict lifecycle HTTP API for the
 * DEFAULT workspace (additive; the immediate-save PUT /pages writer is left
 * untouched, P3 reconciles it onto drafts).
 *
 * Mirrors Init\Publication\Http\Studio\PublicationStudioController and reuses
 * the generic VersionedStateStudioPayloads (command-result + stale-draft
 * envelopes) plus the same ConcurrencyException/StaleDraftMergeRequiredException
 * -> 409 mapping. History + restore go through the GENERIC versioned-state
 * endpoints and are intentionally NOT duplicated here.
 */
final class DocumentStudioController extends Controller
{
    /**
     * A branch scope id is `branch:{profileUuid}:{branchName}` (see
     * DocumentBranchDraftStore::scopeId). The studio only ever sends a scope the
     * backend itself minted (metadataBaseline.scopeId), but validate the shape at
     * the edge so a malformed/tampered scope can't reach the projector and blow up
     * the branch-draft insert (profile_id is a uuid column) as an opaque SQL 500.
     * The branch name may contain ':' (parseScope splits with limit 3), so match
     * the rest greedily after the uuid.
     */
    private const SCOPE_ID_REGEX = '/^branch:[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}:.+$/';

    public function state(
        Request $request,
        string $document,
        DocumentEventQuery $events,
        PhotonAuthorizer $authorizer,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);

        return response()->json([
            'document' => $this->recordPayload($record),
            'editorState' => $events->editorState($record),
        ]);
    }

    public function saveDraft(
        Request $request,
        string $document,
        CommandBus $commands,
        DocumentEventQuery $events,
        PhotonAuthorizer $authorizer,
        VersionedStateStudioPayloads $payloads,
        YDocSnapshotter $snapshotter,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);

        // A1/P5/P3b — a per-draft body needs the body-descriptor move event the
        // Document aggregate applies on publish; that machinery is gated behind
        // `es_draft_body`. With the flag OFF a body snapshot is still PROHIBITED
        // (rejected loudly so it is never silently lost on publish). With the flag
        // ON we accept a body snapshot via EITHER channel: `blocks` (A1/P4-profile —
        // the studio sends the canvas blocks and the server synthesizes the
        // photon-yjs snapshot in-process, no untrusted upload, no two-phase saga) OR
        // `temporaryUploadId` (the immediate-save writer's channel). Exactly one is
        // required when a bodySnapshot is present.
        $draftBodyEnabled = (bool) config('photon.es_draft_body', false);
        $validated = $request->validate([
            // Staging into a release ("add to release") OR a scoped profile-branch
            // draft can omit the document — the page's CURRENT payload is recorded
            // as-is. A normal default-workspace draft save still requires it.
            'document' => [
                Rule::requiredIf(fn (): bool => blank($request->input('releaseId'))
                    && blank($request->input('scopeId'))),
                'array',
            ],
            // min:1 so an empty {} 422s like any other channel-less bodySnapshot
            // (rather than being silently dropped as a metadata-only draft).
            'bodySnapshot' => $draftBodyEnabled ? ['nullable', 'array', 'min:1'] : ['prohibited'],
            'bodySnapshot.locale' => ['required_with:bodySnapshot', 'string', 'max:32'],
            'bodySnapshot.temporaryUploadId' => ['nullable', 'string', 'max:255'],
            'bodySnapshot.blocks' => ['nullable', 'array'],
            'scopeId' => $this->scopeIdRules(),
            'releaseId' => ['nullable', 'string'],
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        $documentId = (string) $record->getKey();

        $releaseId = isset($validated['releaseId']) ? (string) $validated['releaseId'] : null;
        $bodySnapshot = $this->resolveBodySnapshotInput($validated, $snapshotter);

        return $this->dispatch(
            fn () => $commands->dispatch(new SaveDocumentDraft(
                documentId: $documentId,
                documentPayload: is_array($validated['document'] ?? null) ? $validated['document'] : [],
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated, $releaseId),
                scopeId: isset($validated['scopeId']) ? (string) $validated['scopeId'] : null,
                releaseId: $releaseId,
                bodySnapshot: $bodySnapshot,
            )),
            $documentId,
            $payloads,
        );
    }

    /**
     * Build the body snapshot input from the validated request, or null when no
     * bodySnapshot was sent. Prefers the server-snapshot `blocks` channel (the
     * studio sends raw canvas blocks, encoded server-side) over the
     * `temporaryUploadId` channel; a bodySnapshot carrying NEITHER is a 422.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveBodySnapshotInput(array $validated, YDocSnapshotter $snapshotter): ?DocumentBodySnapshotInput
    {
        $body = $validated['bodySnapshot'] ?? null;

        if (! is_array($body)) {
            return null;
        }

        $locale = (string) ($body['locale'] ?? '');

        if (isset($body['blocks']) && is_array($body['blocks'])) {
            /** @var array<int, array<string, mixed>> $blocks */
            $blocks = array_values(array_filter($body['blocks'], 'is_array'));

            return DocumentBodySnapshotInput::fromServerSnapshot(
                $locale,
                $snapshotter->encodeBlocks($blocks),
            );
        }

        $temporaryUploadId = is_string($body['temporaryUploadId'] ?? null) ? trim($body['temporaryUploadId']) : '';

        if ($temporaryUploadId !== '') {
            return DocumentBodySnapshotInput::fromTemporaryUpload($locale, $temporaryUploadId);
        }

        // A bodySnapshot was sent but carries neither channel — reject loudly rather
        // than silently dropping the body (which would publish without it).
        throw ValidationException::withMessages([
            'bodySnapshot' => 'A body snapshot requires either blocks or a temporaryUploadId.',
        ]);
    }

    public function publish(
        Request $request,
        string $document,
        CommandBus $commands,
        DocumentEventQuery $events,
        PhotonAuthorizer $authorizer,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);
        $validated = $request->validate([
            'scopeId' => $this->scopeIdRules(),
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        $documentId = (string) $record->getKey();

        return $this->dispatch(
            fn () => $commands->dispatch(new PublishDocument(
                documentId: $documentId,
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
                scopeId: isset($validated['scopeId']) ? (string) $validated['scopeId'] : null,
            )),
            $documentId,
            $payloads,
        );
    }

    public function discardDraft(
        Request $request,
        string $document,
        CommandBus $commands,
        DocumentEventQuery $events,
        PhotonAuthorizer $authorizer,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);
        $validated = $request->validate([
            'scopeId' => $this->scopeIdRules(),
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        $documentId = (string) $record->getKey();

        return $this->dispatch(
            fn () => $commands->dispatch(new DiscardDocumentDraft(
                documentId: $documentId,
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
                scopeId: isset($validated['scopeId']) ? (string) $validated['scopeId'] : null,
            )),
            $documentId,
            $payloads,
        );
    }

    public function conflict(
        Request $request,
        string $document,
        PhotonAuthorizer $authorizer,
        StaleDraftDetector $drafts,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);

        $resolution = $drafts->resolve(DocumentAggregate::TYPE, (string) $record->getKey());

        return response()->json([
            'staleDraft' => $payloads->staleDraft($resolution),
        ]);
    }

    public function resolveConflict(
        Request $request,
        string $document,
        CommandBus $commands,
        DocumentEventQuery $events,
        PhotonAuthorizer $authorizer,
        StaleDraftDetector $drafts,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->document($document);
        $this->authorize($request, $record, $authorizer);
        $validated = $request->validate([
            'field_selections' => ['required', 'array'],
            'field_selections.*' => ['required', 'in:draft,current'],
            'scopeId' => $this->scopeIdRules(),
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        $documentId = (string) $record->getKey();

        // The default workspace has no merge-surface provider, so there is never
        // a manual conflict to resolve. Return a clean 409 rather than letting
        // the handler throw a LogicException (which would surface as a 500).
        // When a merge surface ships (P4) requiresManualMerge() can be true and
        // this dispatches normally.
        if (! $drafts->resolve(DocumentAggregate::TYPE, $documentId)->requiresManualMerge()) {
            return response()->json([
                'ok' => false,
                'code' => 'no_conflict_to_resolve',
                'message' => 'This page has no draft conflict that requires manual resolution.',
            ], 409);
        }

        return $this->dispatch(
            fn () => $commands->dispatch(new ResolveDocumentDraftConflict(
                documentId: $documentId,
                fieldSelections: $validated['field_selections'],
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
                scopeId: isset($validated['scopeId']) ? (string) $validated['scopeId'] : null,
            )),
            $documentId,
            $payloads,
        );
    }

    private function document(string $document): DocumentView
    {
        $candidate = rawurldecode($document);

        if (Str::isUuid($candidate)) {
            $record = DocumentView::query()->find($candidate);

            if ($record instanceof DocumentView) {
                return $record;
            }
        }

        $record = DocumentView::query()->where('page_key', $candidate)->first();

        if ($record instanceof DocumentView) {
            return $record;
        }

        throw new NotFoundHttpException('Page document was not found.');
    }

    private function authorize(Request $request, DocumentView $record, PhotonAuthorizer $authorizer): void
    {
        $pageKey = is_string($record->getAttribute('page_key'))
            ? (string) $record->getAttribute('page_key')
            : (string) $record->getKey();

        abort_unless(
            $authorizer->canManage($request, $pageKey),
            403,
            'You are not allowed to manage this page.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function recordPayload(DocumentView $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'pageKey' => is_string($record->getAttribute('page_key')) ? (string) $record->getAttribute('page_key') : null,
            'route' => is_string($record->getAttribute('route')) ? (string) $record->getAttribute('route') : null,
            'status' => (string) $record->getAttribute('status'),
            'documentPayload' => is_array($record->document_payload) ? $record->document_payload : null,
            'currentPayload' => is_array($record->current_payload) ? $record->current_payload : null,
            'draftPayload' => is_array($record->draft_payload) ? $record->draft_payload : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function expectedVersion(DocumentView $record, DocumentEventQuery $events, array $input, ?string $releaseId = null): int
    {
        if (isset($input['expected_aggregate_version'])) {
            return (int) $input['expected_aggregate_version'];
        }

        // Staging into a release tracks a SEPARATE per-(release, aggregate)
        // version (release_aggregate_versions), independent of the live stream.
        if ($releaseId !== null && trim($releaseId) !== '') {
            $version = DB::table('release_aggregate_versions')
                ->where('release_id', $releaseId)
                ->where('aggregate_type', DocumentAggregate::TYPE)
                ->where('aggregate_id', (string) $record->getKey())
                ->value('version');

            return is_numeric($version) ? max(0, (int) $version) : 0;
        }

        return $events->latestAggregateVersion((string) $record->getKey());
    }

    /**
     * Validation rules for an optional branch scope id. Shared across the
     * lifecycle routes so a malformed scope is a clean 422 at the edge, never a
     * projector-level SQL error.
     *
     * @return array<int, mixed>
     */
    private function scopeIdRules(): array
    {
        return ['nullable', 'string', 'regex:'.self::SCOPE_ID_REGEX];
    }

    /**
     * @param  \Closure(): mixed  $dispatch
     */
    private function dispatch(
        \Closure $dispatch,
        string $documentId,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        try {
            $dispatch();
        } catch (DocumentBodySnapshotRejected $exception) {
            // A1/P5/P3b — a rejected draft body snapshot (bad/foreign temporary
            // upload, or a body-less page) is user/state error, not a 500.
            // Mirror the immediate-save writer (SavePhotonPageController).
            return response()->json([
                'ok' => false,
                'code' => 'document_body_snapshot_rejected',
                'message' => $exception->getMessage(),
            ], 422);
        } catch (StaleDraftMergeRequiredException $exception) {
            return response()->json([
                'ok' => false,
                'staleDraft' => $payloads->staleDraft($exception->resolution),
            ], 409);
        } catch (ConcurrencyException $exception) {
            return response()->json([
                'ok' => false,
                'conflict' => [
                    'kind' => 'concurrency',
                    'message' => $exception->getMessage(),
                    'aggregateType' => $exception->aggregateType,
                    'aggregateId' => $exception->aggregateId,
                    'expectedAggregateVersion' => $exception->expectedVersion,
                    'actualAggregateVersion' => $exception->actualVersion,
                ],
            ], 409);
        }

        return response()->json($payloads->commandResult(
            [
                'aggregateType' => DocumentAggregate::TYPE,
                'aggregateId' => $documentId,
            ],
            app(CausationContext::class)->lastRecordedEventId(),
        ));
    }
}
