<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Commands;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;

final class SaveProductDraft extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $payload,
        int $expectedAggregateVersion,
        public readonly ?string $releaseId = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Product::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
