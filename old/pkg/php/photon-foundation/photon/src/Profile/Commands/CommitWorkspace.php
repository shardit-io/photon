<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Commands;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class CommitWorkspace extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $tree
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $changeSummary
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $branchName,
        public readonly array $tree,
        public readonly array $parents,
        public readonly string $message,
        public readonly array $changeSummary,
        public readonly array $actor,
        public readonly ?string $expectedHeadRevisionId,
    ) {
        parent::__construct(null);
    }

    public function aggregateType(): string
    {
        return Profile::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->profileId;
    }
}
