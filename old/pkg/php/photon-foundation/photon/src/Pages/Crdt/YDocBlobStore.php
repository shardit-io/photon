<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Files\BlobStorage;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use Init\Photon\VersionedState\Files\TwoPhaseUploadRequest;
use Init\Photon\VersionedState\Files\TwoPhaseUploadWorkflow;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class YDocBlobStore
{
    private const SNAPSHOT_PREFIX = 'crdt-snapshots';

    private const SNAPSHOT_FILENAME = 'snapshot.json';

    private const SNAPSHOT_UPLOAD_CONTEXT = 'photon';

    private const UPLOAD_AGGREGATE_TYPE = 'document_body_snapshot';

    private const INLINE_PREFIX = 'inline://';

    public function __construct(
        private readonly BlobStorage $blobStorage,
        private readonly YDocSnapshotter $snapshotter,
        private readonly TwoPhaseUploadWorkflow $twoPhaseUploadWorkflow,
    ) {}

    public function finalize(string $documentId, string $eventId, DocumentBodySnapshotInput $input): DocumentBodySnapshotDescriptor
    {
        if ($input->hasServerSnapshot()) {
            // Server-synthesized body (profile→ES reconcile): the contents are an
            // already-encoded photon-yjs snapshot, not an untrusted upload, so there
            // is no temporary upload to resolve. Persist directly to the same
            // content-addressed permanent key the temporary-upload path finalizes to,
            // reusing the identical descriptor + checksum (dedup/archive) contract.
            return $this->persistSnapshotAtKey(
                $this->permanentKey($documentId, $eventId),
                $eventId,
                (string) $input->serverSnapshotContents,
            );
        }

        if (! $input->hasTemporaryUpload()) {
            throw new \InvalidArgumentException('Document body snapshot input must contain a temporary upload id or server snapshot contents.');
        }

        $temporaryUpload = $this->resolveTemporaryUpload($input);
        $contents = $this->temporaryUploadContents($temporaryUpload);
        $this->snapshotter->decodeBlocks($contents);
        $stagedBlob = $this->stageSnapshot($documentId, $temporaryUpload, $contents);
        $workflowContext = $this->workflowContext();
        $targetKey = $this->permanentKey($documentId, $eventId);

        try {
            $permanentBlob = $this->twoPhaseUploadWorkflow->execute(
                $workflowContext,
                TwoPhaseUploadRequest::finalize(
                    aggregateType: self::UPLOAD_AGGREGATE_TYPE,
                    aggregateId: $this->uploadAggregateId($documentId, $eventId),
                    aggregateVersion: 0,
                    field: 'snapshot',
                    stagedBlob: $stagedBlob,
                    targetKey: $targetKey,
                    targetEventId: $eventId,
                ),
            );
        } catch (\Throwable $exception) {
            $this->cleanupStagedSnapshot($workflowContext, $documentId, $eventId, $stagedBlob);

            throw $exception;
        }

        if (! $permanentBlob instanceof PermanentBlobReference) {
            throw new \RuntimeException('CRDT snapshot workflow did not return a permanent blob reference.');
        }

        $this->deleteTemporaryUpload($temporaryUpload);

        return $this->descriptorFromPermanentBlob($permanentBlob, $eventId);
    }

    public function read(DocumentBodySnapshotDescriptor $descriptor): string
    {
        return $this->prefetch($descriptor)->contents();
    }

    public function prefetch(DocumentBodySnapshotDescriptor $descriptor): PrefetchedDocumentBodySnapshot
    {
        if (str_starts_with($descriptor->snapshotUrl, self::INLINE_PREFIX)) {
            throw DocumentBodySnapshotUnavailable::remediationRequired($descriptor->snapshotUrl);
        }

        $key = $this->keyFromUrl($descriptor->snapshotUrl);
        $stream = Storage::disk($this->permanentDisk())->readStream($key);

        if (! is_resource($stream)) {
            throw DocumentBodySnapshotUnavailable::missing($descriptor->snapshotUrl);
        }

        return new PrefetchedDocumentBodySnapshot($descriptor, stream: $stream);
    }

    public function delete(DocumentBodySnapshotDescriptor $descriptor): void
    {
        if (str_starts_with($descriptor->snapshotUrl, self::INLINE_PREFIX)) {
            return;
        }

        Storage::disk($this->permanentDisk())->delete($this->keyFromUrl($descriptor->snapshotUrl));
    }

    public function persistBackfilledSnapshot(string $documentId, string $eventId, string $contents): DocumentBodySnapshotDescriptor
    {
        return $this->persistSnapshotAtKey(
            $this->permanentKey($documentId, $eventId),
            $eventId,
            $contents,
        );
    }

    public function persistBackfilledAggregateSnapshot(string $aggregateId, string $eventId, string $contents): DocumentBodySnapshotDescriptor
    {
        return $this->persistSnapshotAtKey(
            $this->backfilledAggregateKey($aggregateId, $eventId),
            $eventId,
            $contents,
        );
    }

    /**
     * Archive (recoverable) then delete a superseded or abandoned body snapshot.
     * `$archiveScopeId` only shapes the archive DESTINATION path; the live blob
     * deleted is resolved from the descriptor's snapshotUrl, independent of it.
     * Callers pass the owning document_id for a superseded snapshot, or the body
     * aggregate id for an abandoned draft body (A1/P3c).
     */
    public function archiveSupersededSnapshot(
        string $archiveScopeId,
        string $locale,
        DocumentBodySnapshotDescriptor $descriptor,
    ): DocumentBodySnapshotArchiveResult {
        if (str_starts_with($descriptor->snapshotUrl, self::INLINE_PREFIX)) {
            return DocumentBodySnapshotArchiveResult::retainedUnavailable(
                'Inline snapshots are not archived from the superseded-blob path.',
            );
        }

        $archiveDisk = trim((string) config('photon.versioned_state.partitions.archive_storage.disk', ''));
        $archivePrefix = trim((string) config('photon.versioned_state.partitions.archive_storage.prefix', ''));

        if ($archiveDisk === '' || $archivePrefix === '') {
            return DocumentBodySnapshotArchiveResult::retainedUnconfigured();
        }

        $key = $this->keyFromUrl($descriptor->snapshotUrl);
        try {
            $contents = $this->validatedArchiveSnapshotContents($descriptor);
        } catch (DocumentBodySnapshotUnavailable $exception) {
            return DocumentBodySnapshotArchiveResult::retainedUnavailable($exception->getMessage());
        }
        $path = sprintf(
            '%s/crdt-snapshots/%s/%s/%s.json',
            trim($archivePrefix, '/'),
            trim($archiveScopeId, '/'),
            trim($locale, '/'),
            trim($descriptor->eventId, '/'),
        );

        try {
            $encoded = json_encode([
                'snapshot_url' => $descriptor->snapshotUrl,
                'size_bytes' => $descriptor->sizeBytes,
                'checksum' => $descriptor->checksum,
                'event_id' => $descriptor->eventId,
                'snapshot' => base64_encode($contents),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $written = Storage::disk($archiveDisk)->put($path, $encoded);
        } catch (\Throwable $exception) {
            return DocumentBodySnapshotArchiveResult::retainedFailed($exception->getMessage());
        }

        if ($written === false) {
            return DocumentBodySnapshotArchiveResult::retainedFailed(
                'Archive storage refused the superseded document body snapshot write.',
            );
        }

        Storage::disk($this->permanentDisk())->delete($key);

        return DocumentBodySnapshotArchiveResult::archived();
    }

    private function validatedArchiveSnapshotContents(DocumentBodySnapshotDescriptor $descriptor): string
    {
        $contents = $this->prefetch($descriptor)->contents();

        try {
            $this->snapshotter->decodeBlocks($contents);
        } catch (\Throwable) {
            throw DocumentBodySnapshotUnavailable::corrupt($descriptor->snapshotUrl);
        }

        return $contents;
    }

    private function persistSnapshotAtKey(string $key, string $eventId, string $contents): DocumentBodySnapshotDescriptor
    {
        $this->snapshotter->decodeBlocks($contents);

        $reference = new PermanentBlobReference(
            key: $key,
            originalFilename: self::SNAPSHOT_FILENAME,
            contentType: 'application/json',
            sizeBytes: strlen($contents),
            checksum: hash('sha256', $contents),
        );
        $written = Storage::disk($this->permanentDisk())->put($reference->key, $contents);

        if ($written === false) {
            throw new \RuntimeException('Failed to persist the remediated document body snapshot.');
        }

        return $this->descriptorFromPermanentBlob($reference, $eventId);
    }

    private function resolveTemporaryUpload(DocumentBodySnapshotInput $input): TemporaryUpload
    {
        $temporaryUpload = TemporaryUpload::query()
            ->where('uuid', $input->temporaryUploadId)
            ->first();

        if (! $temporaryUpload instanceof TemporaryUpload) {
            throw new \RuntimeException('Temporary upload not found.');
        }

        if ($temporaryUpload->hasExpired()) {
            throw new \RuntimeException('Temporary upload has expired.');
        }

        if ($this->temporaryUploadString($temporaryUpload, 'context') !== self::SNAPSHOT_UPLOAD_CONTEXT) {
            throw DocumentBodySnapshotRejected::invalidContext();
        }

        $currentUser = Auth::user();
        $uploadedByType = $this->temporaryUploadNullableString($temporaryUpload, 'uploaded_by_type');
        $uploadedById = $this->temporaryUploadNullableString($temporaryUpload, 'uploaded_by_id');

        if (
            $uploadedByType !== null
            && $uploadedById !== null
            && (
                ! is_object($currentUser)
                || $uploadedByType !== $currentUser::class
                || $uploadedById !== (string) $currentUser->getAuthIdentifier()
            )
        ) {
            throw DocumentBodySnapshotRejected::ownerMismatch();
        }

        $sourceDocumentId = $temporaryUpload->metadata['documentId'] ?? null;

        if (
            $input->expectedSourceDocumentId !== null
            && is_string($sourceDocumentId)
            && trim($sourceDocumentId) !== ''
            && trim($sourceDocumentId) !== $input->expectedSourceDocumentId
        ) {
            throw DocumentBodySnapshotRejected::wrongDocument();
        }

        return $temporaryUpload;
    }

    private function temporaryUploadContents(TemporaryUpload $temporaryUpload): string
    {
        $media = $temporaryUpload->getFirstMedia($temporaryUpload->collectionName());

        if (! $media instanceof Media) {
            throw new \RuntimeException('Temporary upload media is missing.');
        }

        $contents = Storage::disk($media->disk)->get($media->getPathRelativeToRoot());

        if (! is_string($contents)) {
            throw new \RuntimeException('Temporary upload contents are unreadable.');
        }

        return $contents;
    }

    private function stageSnapshot(string $documentId, TemporaryUpload $temporaryUpload, string $contents): StagedBlobReference
    {
        $originalFilename = trim($this->temporaryUploadString($temporaryUpload, 'original_file_name'));
        $filename = $originalFilename !== '' ? $originalFilename : self::SNAPSHOT_FILENAME;
        $stagingKey = sprintf(
            '%s/%s/%s-%s',
            $this->stagingPrefix(),
            self::SNAPSHOT_UPLOAD_CONTEXT,
            trim($documentId, '/'),
            Str::uuid7()->toString().'-'.basename($filename),
        );

        Storage::disk($this->stagingDisk())->put($stagingKey, $contents);

        return new StagedBlobReference(
            stagingKey: $stagingKey,
            originalFilename: $filename,
            contentType: $this->temporaryUploadNullableString($temporaryUpload, 'mime_type') ?: 'application/json',
            sizeBytes: strlen($contents),
            checksum: hash('sha256', $contents),
            uploadedBy: $this->uploadedBy($temporaryUpload),
            context: self::SNAPSHOT_UPLOAD_CONTEXT,
        );
    }

    private function keyFromUrl(string $snapshotUrl): string
    {
        $needle = self::SNAPSHOT_PREFIX.'/';
        $position = strpos($snapshotUrl, $needle);

        if ($position !== false) {
            return substr($snapshotUrl, $position);
        }

        $path = (string) parse_url($snapshotUrl, PHP_URL_PATH);
        $position = strpos($path, $needle);

        if ($position === false) {
            throw DocumentBodySnapshotUnavailable::missing($snapshotUrl);
        }

        return substr($path, $position);
    }

    private function permanentDisk(): string
    {
        return (string) config('photon.versioned_state.files.permanent_disk', config('filesystems.default'));
    }

    private function stagingDisk(): string
    {
        return (string) config('photon.versioned_state.files.staging_disk', config('filesystems.default'));
    }

    private function stagingPrefix(): string
    {
        return trim((string) config('photon.versioned_state.files.staging_prefix', 'staging'), '/');
    }

    private function permanentKey(string $documentId, string $eventId): string
    {
        return sprintf(
            '%s/%s/%s',
            self::SNAPSHOT_PREFIX,
            trim($documentId, '/'),
            trim($eventId, '/').'/'.self::SNAPSHOT_FILENAME,
        );
    }

    private function backfilledAggregateKey(string $aggregateId, string $eventId): string
    {
        return sprintf(
            '%s/%s/%s',
            self::SNAPSHOT_PREFIX,
            trim($aggregateId, '/'),
            trim($eventId, '/').'/'.self::SNAPSHOT_FILENAME,
        );
    }

    private function uploadAggregateId(string $documentId, string $eventId): string
    {
        // File finalization events store aggregate ids in UUID-typed write guards.
        // The document-body snapshot event id is already a stable UUID for this workflow.
        return trim($eventId, '/');
    }

    private function workflowContext(): WorkflowContext
    {
        $ambient = WorkflowContext::current();

        if ($ambient instanceof WorkflowContext) {
            return new WorkflowContext(
                correlationId: $ambient->correlationId,
                commandId: (string) Str::uuid7(),
                parentEventId: $ambient->parentEventId,
                actor: $ambient->actor,
                operationId: $ambient->operationId,
            );
        }

        return new WorkflowContext(
            correlationId: (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: null,
        );
    }

    private function cleanupStagedSnapshot(
        WorkflowContext $context,
        string $documentId,
        string $eventId,
        StagedBlobReference $stagedBlob,
    ): void {
        try {
            $this->twoPhaseUploadWorkflow->execute(
                $context,
                TwoPhaseUploadRequest::cleanup(
                    aggregateType: self::UPLOAD_AGGREGATE_TYPE,
                    aggregateId: $this->uploadAggregateId($documentId, $eventId),
                    field: 'snapshot',
                    stagedBlob: $stagedBlob,
                ),
            );
        } catch (\Throwable) {
            $this->blobStorage->deleteStagedBlob($stagedBlob);
        }
    }

    private function deleteTemporaryUpload(TemporaryUpload $temporaryUpload): void
    {
        $temporaryUpload->clearMediaCollection($temporaryUpload->collectionName());
    }

    private function uploadedBy(TemporaryUpload $temporaryUpload): ?string
    {
        $uploadedByType = $this->temporaryUploadNullableString($temporaryUpload, 'uploaded_by_type');
        $uploadedById = $this->temporaryUploadNullableString($temporaryUpload, 'uploaded_by_id');

        if ($uploadedByType === null || $uploadedById === null) {
            return null;
        }

        return json_encode([
            'type' => class_basename($uploadedByType),
            'id' => $uploadedById,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function temporaryUploadString(TemporaryUpload $temporaryUpload, string $attribute): string
    {
        return (string) $temporaryUpload->getAttribute($attribute);
    }

    private function temporaryUploadNullableString(TemporaryUpload $temporaryUpload, string $attribute): ?string
    {
        $value = $temporaryUpload->getAttribute($attribute);

        return is_scalar($value) ? (string) $value : null;
    }

    private function descriptorFromPermanentBlob(PermanentBlobReference $reference, string $eventId): DocumentBodySnapshotDescriptor
    {
        return new DocumentBodySnapshotDescriptor(
            snapshotUrl: $this->blobStorage->publicUrl($reference),
            sizeBytes: (int) ($reference->sizeBytes ?? 0),
            checksum: (string) ($reference->checksum ?? ''),
            eventId: $eventId,
        );
    }
}
