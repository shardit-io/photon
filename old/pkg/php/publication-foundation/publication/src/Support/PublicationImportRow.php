<?php

declare(strict_types=1);

namespace Init\Publication\Support;

final readonly class PublicationImportRow
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $rowKey,
        public string $aggregateId,
        public string $entityCode,
        public string $slug,
        public array $payload,
    ) {}
}
