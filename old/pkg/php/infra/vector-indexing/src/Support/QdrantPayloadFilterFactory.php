<?php

namespace Init\VectorIndexing\Support;

class QdrantPayloadFilterFactory
{
    /**
     * @param array<string, scalar|null> $filters
     * @return array<string, mixed>|null
     */
    public function make(array $filters): ?array
    {
        $must = [];

        foreach ($filters as $field => $value) {
            if ($value === null) {
                continue;
            }

            $must[] = [
                'key' => $field,
                'match' => [
                    'value' => $value,
                ],
            ];
        }

        if ($must === []) {
            return null;
        }

        return [
            'must' => $must,
        ];
    }
}
