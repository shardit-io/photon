<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Crdt\YDocBlobStore;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\VersionedState\EventStore;

final class CreateDocumentHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly YDocBlobStore $blobStore,
    ) {}

    public function handle(CreateDocument $command): void
    {
        $this->events->append(
            new DocumentCreated($command->documentId, $command->pageKey, $command->documentPayload),
            Document::TYPE,
            $command->documentId,
            $command->expectedAggregateVersion,
        );

        $this->events->append(
            new DocumentBodyProvisioned($command->pageKey),
            DocumentBody::TYPE,
            $command->bodyAggregateId,
            expectedAggregateVersion: null,
        );

        $this->events->append(
            new DocumentBodyLinked($command->bodyReferenceId, $command->bodyAggregateId),
            Document::TYPE,
            $command->documentId,
            1,
        );

        if ($command->initialBodySnapshot !== null) {
            $eventId = (string) Str::uuid7();
            $descriptor = $this->blobStore->finalize(
                $command->documentId,
                $eventId,
                $command->initialBodySnapshot,
            );

            try {
                $this->events->append(
                    DocumentBodyApplied::forLocale(
                        locale: $command->initialBodySnapshot->locale,
                        snapshotUrl: $descriptor->snapshotUrl,
                        sizeBytes: $descriptor->sizeBytes,
                        checksum: $descriptor->checksum,
                        eventId: $eventId,
                    ),
                    DocumentBody::TYPE,
                    $command->bodyAggregateId,
                    expectedAggregateVersion: null,
                );
            } catch (\Throwable $exception) {
                $this->blobStore->delete($descriptor);

                throw $exception;
            }
        }
    }
}
