<?php

namespace Init\VectorIndexing\Actions;

use Illuminate\Support\Facades\DB;

class ResetVectorIndexTrackingAction
{
    /**
     * @param array<int, string>|null $indexKeys
     * @return array{states:int, syncs:int}
     */
    public function execute(?array $indexKeys = null): array
    {
        $indexKeys = array_values(array_unique(array_filter(
            $indexKeys ?? [],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        $states = DB::table('vector_index_states');
        $syncs = DB::table('vector_index_syncs');

        if ($indexKeys !== []) {
            $states->whereIn('index_key', $indexKeys);
            $syncs->whereIn('index_key', $indexKeys);
        }

        return [
            'states' => $states->delete(),
            'syncs' => $syncs->delete(),
        ];
    }
}
