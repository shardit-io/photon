<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class CreateDocument extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $documentPayload
     */
    public function __construct(
        public readonly string $documentId,
        public readonly string $pageKey,
        public readonly array $documentPayload,
        public readonly string $bodyAggregateId,
        public readonly string $bodyReferenceId,
        public readonly ?DocumentBodySnapshotInput $initialBodySnapshot = null,
    ) {
        parent::__construct(0);
    }

    public function aggregateType(): string
    {
        return Document::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->documentId;
    }
}
