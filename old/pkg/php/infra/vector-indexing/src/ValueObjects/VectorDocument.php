<?php

namespace Init\VectorIndexing\ValueObjects;

use DateTimeInterface;

class VectorDocument
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly string $id,
        public readonly string $text,
        public readonly array $payload = [],
        public readonly ?DateTimeInterface $sourceUpdatedAt = null,
    ) {}
}
