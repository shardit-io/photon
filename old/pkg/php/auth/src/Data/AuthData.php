<?php

namespace Init\Auth\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

class AuthData extends Data
{
    public function __construct(
        public string $token,
        public UserData $user,

        #[DataCollectionOf(RoleData::class)]
        public DataCollection $roles,
    ) {}
}
