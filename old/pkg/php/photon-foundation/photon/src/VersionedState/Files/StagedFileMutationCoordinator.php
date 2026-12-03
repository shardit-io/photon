<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Files\Events\EntityCreationFailed;
use Init\Photon\VersionedState\Temporal\WorkflowClient;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class StagedFileMutationCoordinator
{
    public function __construct(
        private readonly WorkflowClient $workflowClient,
        private readonly BlobStorage $blobStorage,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return list<PendingStagedFileUpload>
     */
    public function collect(array $data): array
    {
        $uploads = [];
        $this->walk($data, '', $uploads);

        return $uploads;
    }

    /**
     * @param  class-string<EventSourcedResource>  $resourceClass
     * @param  list<PendingStagedFileUpload>  $uploads
     */
    public function finalize(
        string $resourceClass,
        WorkflowContext $workflowContext,
        string $aggregateId,
        int $aggregateVersion,
        array $uploads,
    ): void {
        if ($uploads === []) {
            return;
        }

        $requests = array_map(
            static fn (PendingStagedFileUpload $upload) => TwoPhaseUploadRequest::finalize(
                aggregateType: $resourceClass::fileUploadAggregateType(),
                aggregateId: $aggregateId,
                aggregateVersion: $aggregateVersion,
                field: $upload->field,
                stagedBlob: $upload->reference,
            ),
            $uploads
        );

        $this->workflowClient->start(
            BatchTwoPhaseUploadWorkflow::class,
            $workflowContext,
            $workflowContext,
            new BatchTwoPhaseUploadRequest($requests),
        );
    }

    /**
     * @param  class-string<EventSourcedResource>  $resourceClass
     * @param  list<PendingStagedFileUpload>  $uploads
     */
    public function cleanup(
        string $resourceClass,
        WorkflowContext $workflowContext,
        string $aggregateId,
        array $uploads,
    ): void {
        // For cleanup on request path, we perform batch storage deletion directly
        // to avoid N+1 synchronous Temporal RPC calls and cluster load.
        $references = array_map(fn (PendingStagedFileUpload $upload) => $upload->reference, $uploads);

        if ($references !== []) {
            $this->blobStorage->deleteStagedBlobs($references);
        }
    }

    public function cleanupForEntityCreationFailure(EntityCreationFailed $event): void
    {
        $uploads = $this->uploadsFromFailureEvent($event);

        if ($uploads === []) {
            return;
        }

        $references = array_map(fn (PendingStagedFileUpload $upload) => $upload->reference, $uploads);

        if ($references !== []) {
            $this->blobStorage->deleteStagedBlobs($references);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<PendingStagedFileUpload>  $uploads
     */
    private function walk(array $data, string $prefix, array &$uploads): void
    {
        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_string($value)) {
                if (str_starts_with($value, 'photon-blob:')) {
                    $decoded = BlobReferenceCodec::tryDecode($value);
                    if ($decoded instanceof StagedBlobReference) {
                        $uploads[] = new PendingStagedFileUpload($path, $decoded);
                    }
                }
            } elseif ($value instanceof StagedBlobReference) {
                $uploads[] = new PendingStagedFileUpload($path, $value);
            } elseif (is_array($value)) {
                $this->walk($value, $path, $uploads);
            }
        }
    }

    /**
     * @return list<PendingStagedFileUpload>
     */
    private function uploadsFromFailureEvent(EntityCreationFailed $event): array
    {
        $uploads = [];

        foreach ($event->uploads as $upload) {
            $uploads[] = new PendingStagedFileUpload(
                $upload['field'],
                StagedBlobReference::fromArray($upload['reference']),
            );
        }

        return $uploads;
    }
}
