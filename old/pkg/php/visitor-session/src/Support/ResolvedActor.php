<?php

namespace Init\VisitorSession\Support;

readonly class ResolvedActor
{
    public function __construct(
        public string $type,
        public string $id,
        public bool $authenticated = false,
    ) {}
}
