<?php

namespace Init\Photon\Search\Support;

class PhotonSearchPageCandidate
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly string $route,
        public readonly string $name,
        public readonly array $context = [],
    ) {
    }
}
