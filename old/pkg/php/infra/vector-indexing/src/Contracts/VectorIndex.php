<?php

namespace Init\VectorIndexing\Contracts;

use Illuminate\Support\Collection;
use Init\Qdrant\Dtos\Indexes\PayloadFieldIndex;

interface VectorIndex
{
    public function key(): string;

    public function collection(): string;

    /**
     * @return array<int, PayloadFieldIndex>
     */
    public function payloadIndexes(): array;

    /**
     * @param array<int, string> $ids
     * @return Collection<int, \Init\VectorIndexing\ValueObjects\VectorDocument>
     */
    public function loadDocuments(array $ids): Collection;

    /**
     * @param array<int, string> $ids
     * @return Collection<string, mixed>
     */
    public function hydrateSearchResults(array $ids): Collection;

    public function scan(int $limit): int;

    /**
     * @param callable(array<int, string>): void $callback
     */
    public function chunkDocumentIds(int $chunkSize, callable $callback): void;
}
