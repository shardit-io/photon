<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

final readonly class BulkActionRevertResult
{
    /**
     * @param  array<int, BulkActionRecordResult>  $results
     */
    public function __construct(
        public string $operationId,
        public string $status,
        public string $message,
        public array $results = [],
    ) {}
}
