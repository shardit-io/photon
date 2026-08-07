<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

final readonly class BulkActionReport
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, BulkActionRecordResult>  $results
     */
    public function __construct(
        public string $operationId,
        public string $actionName,
        public BulkActionReversibility $reversibility,
        public array $input,
        public array $results,
    ) {}

    public function hasFailures(): bool
    {
        foreach ($this->results as $result) {
            if (! $result->succeeded()) {
                return true;
            }
        }

        return false;
    }
}
