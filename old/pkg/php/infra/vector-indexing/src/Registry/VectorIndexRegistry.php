<?php

namespace Init\VectorIndexing\Registry;

use Init\VectorIndexing\Contracts\VectorIndex;
use Init\VectorIndexing\Exceptions\UnknownVectorIndexException;
use InvalidArgumentException;

class VectorIndexRegistry
{
    /**
     * @var array<string, VectorIndex>
     */
    private array $indexes = [];

    public function register(VectorIndex $index): void
    {
        if (isset($this->indexes[$index->key()])) {
            throw new InvalidArgumentException(sprintf('Vector index [%s] is already registered.', $index->key()));
        }

        $this->indexes[$index->key()] = $index;
    }

    public function get(string $key): VectorIndex
    {
        return $this->indexes[$key] ?? throw UnknownVectorIndexException::forKey($key);
    }

    /**
     * @return array<string, VectorIndex>
     */
    public function all(): array
    {
        return $this->indexes;
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->indexes);
    }
}
