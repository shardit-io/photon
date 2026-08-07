<?php

namespace Init\Auth\Data;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class UserData extends Data
{
    public function __construct(
        public string|Optional $id,
        public string|Optional $name,
        public string|Optional $email,
        public string|Optional|null $role,
        /** @var array<int, string>|Optional */
        public array|Optional|null $permissions,
    ) {}
}
