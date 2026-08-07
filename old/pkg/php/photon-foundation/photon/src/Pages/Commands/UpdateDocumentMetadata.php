<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class UpdateDocumentMetadata extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $documentPayload
     */
    public function __construct(
        public readonly string $documentId,
        int $expectedAggregateVersion,
        public readonly array $documentPayload,
    ) {
        parent::__construct($expectedAggregateVersion);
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
