<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Commands;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class MergeBranches extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $manualResolutions
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $sourceBranch,
        public readonly string $targetBranch,
        public readonly string $strategy,
        public readonly array $manualResolutions,
        public readonly array $actor,
        public readonly string $message,
        public readonly ?string $expectedSourceHeadRevisionId,
        public readonly ?string $expectedTargetHeadRevisionId,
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
