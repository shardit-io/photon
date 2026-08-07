<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

final readonly class BulkOperationResult
{
    /**
     * @param  array<int, BulkOperationItemResult>  $results
     */
    public function __construct(
        public string $operationId,
        public string $kind,
        public Reversibility $reversibility,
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
