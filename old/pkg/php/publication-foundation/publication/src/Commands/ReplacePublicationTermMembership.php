<?php

declare(strict_types=1);

namespace Init\Publication\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Publication\Aggregates\PublicationTermMembership;

final class ReplacePublicationTermMembership extends Command implements AggregateScopedCommand
{
    /**
     * @param  list<string>  $categoryTermIds
     * @param  list<string>  $tagTermIds
     */
    public function __construct(
        public readonly string $publicationId,
        public readonly string $entityCode,
        public readonly array $categoryTermIds,
        public readonly array $tagTermIds,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return PublicationTermMembership::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->publicationId;
    }
}
