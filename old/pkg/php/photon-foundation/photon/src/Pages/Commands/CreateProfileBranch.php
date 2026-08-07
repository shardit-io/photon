<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Spatie\LaravelData\Data;

class CreateProfileBranch extends Data
{
    public function __construct(
        public readonly string $parentProfileId,
        public readonly string $ownerId,
        public readonly ?string $branchId = null,
    ) {}
}
