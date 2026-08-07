<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Commands;

use Spatie\LaravelData\Data;

class UpdateProfile extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
    ) {}
}
