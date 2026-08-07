<?php

namespace Init\VectorIndexing\Actions;

use Init\VectorIndexing\Enums\VectorIndexSyncStatus;
use Init\VectorIndexing\Models\VectorIndexSync;
use Init\VectorIndexing\Support\VectorIndexingConfig;

class ReleaseStaleVectorIndexSyncReservationsAction
{
    public function __construct(
        private readonly VectorIndexingConfig $config,
    ) {}

    public function execute(): int
    {
        return VectorIndexSync::query()
            ->where('status', VectorIndexSyncStatus::RESERVED->value)
            ->where('reserved_at', '<', now()->subSeconds($this->config->staleReservationSeconds()))
            ->update([
                'status' => VectorIndexSyncStatus::PENDING->value,
                'reservation_token' => null,
                'reserved_at' => null,
                'updated_at' => now(),
            ]);
    }
}
