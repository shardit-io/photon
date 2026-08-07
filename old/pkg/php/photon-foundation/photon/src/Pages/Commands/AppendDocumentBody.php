<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Crdt\DocumentBodySnapshotInput;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class AppendDocumentBody extends Command implements AggregateScopedCommand
{
    public function __construct(
        public readonly string $documentId,
        public readonly string $bodyAggregateId,
        public readonly DocumentBodySnapshotInput $bodySnapshot,
    ) {
        parent::__construct();
    }

    public function aggregateType(): string
    {
        return DocumentBody::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->bodyAggregateId;
    }
}
