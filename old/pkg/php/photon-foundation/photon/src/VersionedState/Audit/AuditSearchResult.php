<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

use Generator;
use InvalidArgumentException;
use Illuminate\Support\Collection;
use Init\Photon\VersionedState\History\OrderedEventRowSource;

final readonly class AuditSearchResult
{
    /**
     * @param  list<array{column:string,direction:'asc'|'desc'}>  $orderBy
     */
    public function __construct(
        private OrderedEventRowSource $rows,
        private AuditCriteria $criteria,
        private array $orderBy = [['column' => 'append_order', 'direction' => 'desc']],
        private ?int $limit = null,
        private ?array $afterCursor = null,
    ) {}

    public function reorder(): self
    {
        return new self($this->rows, $this->criteria, [], $this->limit, $this->afterCursor);
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return new self(
            $this->rows,
            $this->criteria,
            [...$this->orderBy, ['column' => $column, 'direction' => $direction]],
            $this->limit,
            $this->afterCursor,
        );
    }

    public function orderByDesc(string $column): self
    {
        return $this->orderBy($column, 'desc');
    }

    public function limit(int $limit): self
    {
        return new self($this->rows, $this->criteria, $this->orderBy, max(0, $limit), $this->afterCursor);
    }

    public function after(string $cursor): self
    {
        return new self(
            $this->rows,
            $this->criteria,
            $this->orderBy,
            $this->limit,
            $this->decodeCursor($cursor),
        );
    }

    /**
     * @return Collection<int, AuditEntry>
     */
    public function get(): Collection
    {
        return collect($this->page()['entries']);
    }

    /**
     * @return Generator<int, AuditEntry>
     */
    public function cursor(): Generator
    {
        foreach ($this->page()['entries'] as $entry) {
            yield $entry;
        }
    }

    public function count(): int
    {
        if ($this->limit === null) {
            return $this->rows->countAudit($this->criteria);
        }

        $count = 0;

        foreach ($this->cursor() as $_entry) {
            $count++;
        }

        return $count;
    }

    public function nextCursor(): ?string
    {
        return $this->page()['next_cursor'];
    }

    /**
     * @return array{entries:list<AuditEntry>,next_cursor:?string}
     */
    private function page(): array
    {
        $entries = [];
        $lastIncluded = null;
        $hasMore = false;

        foreach ($this->rows->searchAudit($this->criteria, $this->orderBy) as $entry) {
            if (! $this->passesAfterCursor($entry)) {
                continue;
            }

            if ($this->limit !== null && count($entries) >= $this->limit) {
                $hasMore = true;
                break;
            }

            $entries[] = $entry;
            $lastIncluded = $entry;
        }

        return [
            'entries' => $entries,
            'next_cursor' => $hasMore && $lastIncluded instanceof AuditEntry
                ? $this->encodeCursor($lastIncluded)
                : null,
        ];
    }

    private function passesAfterCursor(AuditEntry $entry): bool
    {
        if ($this->afterCursor === null) {
            return true;
        }

        $current = [(int) $entry->append_order, (string) $entry->event_id];
        $cursor = [$this->afterCursor['append_order'], $this->afterCursor['event_id']];

        return $this->cursorDirection() === 'desc'
            ? $current < $cursor
            : $current > $cursor;
    }

    /**
     * @return array{append_order:int,event_id:string,fingerprint:string}
     */
    private function decodeCursor(string $cursor): array
    {
        $normalized = strtr(trim($cursor), '-_', '+/');
        $padding = strlen($normalized) % 4;
        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);

        if (! is_string($decoded) || $decoded === '') {
            throw new InvalidArgumentException('Audit cursor is malformed.');
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Audit cursor is malformed.');
        }

        $appendOrder = $payload['append_order'] ?? null;
        $eventId = $payload['event_id'] ?? null;
        $fingerprint = $payload['fingerprint'] ?? null;

        if (! is_int($appendOrder) || ! is_string($eventId) || $eventId === '' || ! is_string($fingerprint) || $fingerprint === '') {
            throw new InvalidArgumentException('Audit cursor is malformed.');
        }

        if ($fingerprint !== $this->fingerprint()) {
            throw new InvalidArgumentException('Audit cursor does not match the active filters or ordering.');
        }

        return [
            'append_order' => $appendOrder,
            'event_id' => $eventId,
            'fingerprint' => $fingerprint,
        ];
    }

    private function encodeCursor(AuditEntry $entry): string
    {
        return rtrim(strtr(base64_encode((string) json_encode([
            'append_order' => (int) $entry->append_order,
            'event_id' => (string) $entry->event_id,
            'fingerprint' => $this->fingerprint(),
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    private function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            'criteria' => [
                'text' => $this->criteria->text,
                'actor_mode' => $this->criteria->actor?->isSystem() ? 'system' : 'match',
                'actor_value' => $this->criteria->actor?->value,
                'actor_type' => $this->criteria->actor?->type,
                'actor_id' => $this->criteria->actor?->id,
                'actor_label' => $this->criteria->actor?->label,
                'aggregate_type' => $this->criteria->aggregateType,
                'aggregate_id' => $this->criteria->aggregateId,
                'event_type' => $this->criteria->eventType,
                'recorded_from' => $this->criteria->recordedFrom?->format('c'),
                'recorded_until' => $this->criteria->recordedUntil?->format('c'),
                'release_id' => $this->criteria->releaseId,
                'operation_id' => $this->criteria->operationId,
                'correlation_id' => $this->criteria->correlationId,
                'is_correction' => $this->criteria->isCorrection,
                'is_legacy_imported' => $this->criteria->isLegacyImported,
            ],
            'order_by' => $this->orderBy,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Photon live-tail cursors are defined only for append-order scans.
     *
     * @return 'asc'|'desc'
     */
    private function cursorDirection(): string
    {
        $column = $this->orderBy[0]['column'] ?? null;

        if ($column !== 'append_order') {
            throw new InvalidArgumentException('Audit continuation requires append_order to be the primary sort column.');
        }

        return ($this->orderBy[0]['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
    }
}
