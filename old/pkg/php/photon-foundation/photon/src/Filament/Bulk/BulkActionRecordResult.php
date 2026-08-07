<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

final readonly class BulkActionRecordResult
{
    public function __construct(
        public string $recordKey,
        public string $status,
        public ?string $commandClass = null,
        public ?string $errorMessage = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'passed';
    }
}
