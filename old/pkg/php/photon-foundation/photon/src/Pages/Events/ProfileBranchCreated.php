<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Events;

use Spatie\LaravelData\Data;

class ProfileBranchCreated extends Data
{
    public function __construct(
        public readonly string $parentProfileId,
        public readonly string $branchId,
        public readonly string $ownerId,
    ) {}
}
