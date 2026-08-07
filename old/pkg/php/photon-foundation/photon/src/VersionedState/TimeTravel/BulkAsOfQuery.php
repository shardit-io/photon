<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\TimeTravel;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

final class BulkAsOfQuery
{
    private const DEFAULT_MAX_PAGE_SIZE = 100;

    private const DEFAULT_MAX_CHUNK_SIZE = 500;

    public function __construct(
        private readonly AggregateRegistry $aggregates,
        private readonly OrderedEventRowSource $rows,
        private readonly AggregateReconstitutor $reconstitutor,
    ) {}

    /**
     * @return Generator<int, BulkAsOfChunk>
     */
    public function findMany(
        string $aggregateType,
        DateTimeImmutable $timestamp,
        int $chunkSize = 1000,
        ?string $cursor = null,
    ): iterable {
        $nextCursor = $cursor;
        $pageSize = $this->normalizeChunkSize($chunkSize);

        do {
            $page = $this->page($aggregateType, $timestamp, $pageSize, $nextCursor);

            if ($page->items === []) {
                break;
            }

            yield new BulkAsOfChunk(
                items: $page->items,
                nextCursor: $page->nextCursor,
            );

            $nextCursor = $page->nextCursor;
        } while ($nextCursor !== null);
    }

    public function page(
        string $aggregateType,
        DateTimeImmutable $timestamp,
        int $pageSize,
        ?string $cursor = null,
    ): BulkAsOfPage {
        if ($this->aggregates->classFor($aggregateType) === null) {
            return new BulkAsOfPage(items: [], nextCursor: null);
        }

        $limit = $this->normalizePageSize($pageSize);
        $afterAggregateId = $this->decodeCursor($aggregateType, $timestamp, $cursor);
        $aggregateIds = $this->rows->aggregateIdsUpToTimePage($aggregateType, $timestamp, $limit + 1, $afterAggregateId);
        $hasMore = count($aggregateIds) > $limit;
        $selectedIds = array_slice($aggregateIds, 0, $limit);
        $items = [];
        $reconstitutions = $this->reconstitutor->reconstituteManyAt($aggregateType, $selectedIds, $timestamp);

        foreach ($selectedIds as $aggregateId) {
            $aggregate = $reconstitutions[$aggregateId]->aggregate ?? null;

            if ($aggregate === null) {
                continue;
            }

            $items[] = new BulkAsOfItem(
                aggregateId: $aggregateId,
                state: $aggregate,
            );
        }

        return new BulkAsOfPage(
            items: $items,
            nextCursor: $hasMore && $selectedIds !== [] && $items !== []
                ? $this->encodeCursor($aggregateType, $timestamp, $selectedIds[array_key_last($selectedIds)])
                : null,
        );
    }

    private function decodeCursor(
        string $aggregateType,
        DateTimeImmutable $timestamp,
        ?string $cursor,
    ): ?string {
        if ($cursor === null) {
            return null;
        }

        $normalized = strtr(trim($cursor), '-_', '+/');
        $padding = strlen($normalized) % 4;

        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);

        if (! is_string($decoded) || $decoded === '') {
            throw new InvalidArgumentException('Bulk as-of cursor is malformed.');
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Bulk as-of cursor is malformed.');
        }

        $aggregateId = $payload['aggregate_id'] ?? null;
        $fingerprint = $payload['fingerprint'] ?? null;

        if (! is_string($aggregateId) || $aggregateId === '' || ! is_string($fingerprint) || $fingerprint === '') {
            throw new InvalidArgumentException('Bulk as-of cursor is malformed.');
        }

        if ($fingerprint !== $this->fingerprint($aggregateType, $timestamp)) {
            throw new InvalidArgumentException('Bulk as-of cursor does not match the active query.');
        }

        return $aggregateId;
    }

    private function encodeCursor(
        string $aggregateType,
        DateTimeImmutable $timestamp,
        string $aggregateId,
    ): string {
        return rtrim(strtr(base64_encode((string) json_encode([
            'aggregate_id' => $aggregateId,
            'fingerprint' => $this->fingerprint($aggregateType, $timestamp),
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    private function fingerprint(string $aggregateType, DateTimeImmutable $timestamp): string
    {
        return hash('sha256', (string) json_encode([
            'aggregate_type' => $aggregateType,
            'cutoff' => $this->formatTimestamp($timestamp),
        ], JSON_THROW_ON_ERROR));
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }

    private function normalizePageSize(int $requested): int
    {
        return min(
            max(1, $requested),
            max(1, (int) config('photon.versioned_state.time_travel.max_page_size', self::DEFAULT_MAX_PAGE_SIZE)),
        );
    }

    private function normalizeChunkSize(int $requested): int
    {
        return min(
            max(1, $requested),
            max(1, (int) config('photon.versioned_state.time_travel.max_chunk_size', self::DEFAULT_MAX_CHUNK_SIZE)),
        );
    }
}

final readonly class BulkAsOfPage
{
    /**
     * @param  list<BulkAsOfItem>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
    ) {}
}

final readonly class BulkAsOfItem
{
    public function __construct(
        public string $aggregateId,
        public Aggregate $state,
    ) {}
}

final readonly class BulkAsOfChunk implements IteratorAggregate
{
    /**
     * @param  list<BulkAsOfItem>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
    ) {}

    public function getIterator(): Traversable
    {
        yield from $this->items;
    }
}
