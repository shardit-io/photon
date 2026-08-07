<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Handlers\AppendDocumentBodyHandler;
use Init\Photon\Pages\Views\DocumentBodyView;
use Init\Photon\VersionedState\EventStore;

/**
 * Persists a body snapshot onto a (possibly new) DocumentBody aggregate.
 *
 * Pure fabrication (GRASP) extracted from {@see AppendDocumentBodyHandler}
 * so the body-append use case can be reused without going through the command
 * bus. Two callers share it: AppendDocumentBodyHandler (the public append
 * command) and SaveDocumentDraftHandler (provisioning the DISTINCT draft body
 * aggregate a server draft points at — A1/P5/P3b). Behaviour is byte-identical
 * to the original handler: content-addressed finalize, checksum dedup (no event
 * when the locale snapshot is unchanged), and superseded-blob archival after
 * commit.
 *
 * Must run inside the caller's command transaction (the CommandBus opens one per
 * dispatch) so the body append rolls back atomically with the caller's own
 * events on failure.
 */
final class DocumentBodyWriter
{
    public function __construct(
        private readonly EventStore $events,
        private readonly YDocBlobStore $blobStore,
    ) {}

    public function append(
        string $documentId,
        string $bodyAggregateId,
        DocumentBodySnapshotInput $snapshot,
    ): void {
        $bodyView = DocumentBodyView::query()->find($bodyAggregateId);
        $previousDescriptor = DocumentBodySnapshotDescriptor::fromArray(
            (array) (((is_array($bodyView?->locale_snapshots) ? $bodyView->locale_snapshots : [])[$snapshot->locale]) ?? []),
        );
        $eventId = (string) Str::uuid7();
        $descriptor = $this->blobStore->finalize(
            $documentId,
            $eventId,
            $snapshot,
        );

        if (
            $previousDescriptor instanceof DocumentBodySnapshotDescriptor
            && $previousDescriptor->checksum === $descriptor->checksum
        ) {
            $this->blobStore->delete($descriptor);

            return;
        }

        try {
            $this->events->append(
                DocumentBodyApplied::forLocale(
                    locale: $snapshot->locale,
                    snapshotUrl: $descriptor->snapshotUrl,
                    sizeBytes: $descriptor->sizeBytes,
                    checksum: $descriptor->checksum,
                    eventId: $eventId,
                ),
                DocumentBody::TYPE,
                $bodyAggregateId,
                expectedAggregateVersion: null,
            );
        } catch (\Throwable $exception) {
            $this->blobStore->delete($descriptor);

            throw $exception;
        }

        if ($previousDescriptor instanceof DocumentBodySnapshotDescriptor) {
            DB::afterCommit(function () use ($documentId, $snapshot, $previousDescriptor): void {
                $result = $this->blobStore->archiveSupersededSnapshot(
                    $documentId,
                    $snapshot->locale,
                    $previousDescriptor,
                );

                if (! $result->isArchived()) {
                    logger()->warning('Superseded document body snapshot was retained after archive attempt.', [
                        'document_id' => $documentId,
                        'locale' => $snapshot->locale,
                        'event_id' => $previousDescriptor->eventId,
                        'status' => $result->status,
                        'reason' => $result->reason,
                    ]);
                }
            });
        }
    }

    /**
     * Reclaim the blob storage of an ABANDONED draft body aggregate. A1/P5/P3c.
     *
     * PRECONDITION (the caller owns the safety): pass only the id of a body
     * aggregate that is referenced NOWHERE — a distinct draft body a discard or a
     * metadata-only re-save has just dropped. A draft body is only ever held by
     * `draft_body_descriptor` (and the in-memory aggregate); it is never a
     * `Reference` target or the published body until publish rebinds it. Passing a
     * LIVE body id would delete a served blob, so this is a flag-AGNOSTIC mechanism
     * — the draft-body callers gate on `es_draft_body` and decide WHEN to reclaim;
     * the writer never reclaims on its own.
     *
     * Each per-locale snapshot is ARCHIVED (recoverable), then its live blob
     * deleted, via the same content-addressed `archiveSupersededSnapshot` the
     * superseded-blob path uses — a safe no-op when no archive disk is configured.
     * Runs after the caller's transaction commits (the orphan must be durable
     * first) and is strictly best-effort: a storage failure never disturbs the
     * already-committed discard/save. The dark `DocumentBodyView` row is left as
     * negligible metadata (it is unreferenced, so nothing serves it).
     */
    public function archiveAbandonedDraftBody(string $bodyAggregateId): void
    {
        DB::afterCommit(function () use ($bodyAggregateId): void {
            try {
                $view = DocumentBodyView::query()->find($bodyAggregateId);

                if (! $view instanceof DocumentBodyView) {
                    return;
                }

                $snapshots = is_array($view->locale_snapshots) ? $view->locale_snapshots : [];

                foreach ($snapshots as $locale => $raw) {
                    if (! is_array($raw)) {
                        continue;
                    }

                    $descriptor = DocumentBodySnapshotDescriptor::fromArray($raw);

                    if (! $descriptor instanceof DocumentBodySnapshotDescriptor) {
                        continue;
                    }

                    $result = $this->blobStore->archiveSupersededSnapshot($bodyAggregateId, (string) $locale, $descriptor);

                    // 'retained_unconfigured' is the documented safe no-op (no archive
                    // disk set) — don't log it as a problem; only genuine retention
                    // (unavailable/failed blob) is worth surfacing.
                    if (! $result->isArchived() && $result->status !== 'retained_unconfigured') {
                        logger()->warning('Abandoned draft body snapshot retained after archive attempt.', [
                            'body_aggregate_id' => $bodyAggregateId,
                            'locale' => (string) $locale,
                            'event_id' => $descriptor->eventId,
                            'status' => $result->status,
                            'reason' => $result->reason,
                        ]);
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }
}
