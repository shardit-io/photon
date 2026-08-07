<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\UpdateDocumentMetadata;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\VersionedState\EventStore;

final class UpdateDocumentMetadataHandler
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function handle(UpdateDocumentMetadata $command): void
    {
        $this->events->append(
            new DocumentMetadataUpdated($command->documentId, $command->documentPayload),
            Document::TYPE,
            $command->documentId,
            $command->expectedAggregateVersion,
        );
    }
}
