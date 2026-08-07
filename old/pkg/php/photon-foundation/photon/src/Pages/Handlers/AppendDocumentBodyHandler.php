<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Handlers;

use Init\Photon\Pages\Commands\AppendDocumentBody;
use Init\Photon\Pages\Crdt\DocumentBodyWriter;

/**
 * Thin command adapter over {@see DocumentBodyWriter}. The append logic
 * (content-addressed finalize, checksum dedup, superseded-blob archival) lives
 * in the writer so it can be reused outside the command bus — notably by
 * SaveDocumentDraftHandler when provisioning a distinct draft body aggregate.
 */
final class AppendDocumentBodyHandler
{
    public function __construct(
        private readonly DocumentBodyWriter $bodyWriter,
    ) {}

    public function handle(AppendDocumentBody $command): void
    {
        $this->bodyWriter->append(
            $command->documentId,
            $command->bodyAggregateId,
            $command->bodySnapshot,
        );
    }
}
