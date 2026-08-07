<?php

namespace Init\Auth\Data;

use Spatie\LaravelData\Data;

class RoleData extends Data
{
    public function __construct(
        public string $name,
        public string $label,
    ) {}
}
