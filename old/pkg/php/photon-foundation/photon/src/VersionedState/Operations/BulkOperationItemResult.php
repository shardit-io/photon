<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

final readonly class BulkOperationItemResult
{
    public function __construct(
        public string $itemKey,
        public string $status,
        public ?string $commandClass = null,
        public ?string $errorMessage = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'passed';
    }
}
