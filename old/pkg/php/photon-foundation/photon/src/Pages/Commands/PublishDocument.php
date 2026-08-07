<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;

/**
 * Promotes the current server draft to the published surface.
 *
 * Mirrors Init\Publication\Commands\PublishPublication.
 */
final class PublishDocument extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    public function __construct(
        public readonly string $documentId,
        int $expectedAggregateVersion,
        public readonly ?string $scopeId = null,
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
