<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final readonly class StoredEventEnvelope
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $eventId,
        public int $appendOrder,
        public string $aggregateType,
        public string $aggregateId,
        public int $aggregateVersion,
        public string $eventType,
        public int $schemaVersion,
        public array $payload,
        public array $metadata,
        public ?string $parentEventId,
        public ?string $releaseId,
        public ?string $operationId,
        public ?string $correlationId,
        public DateTimeImmutable $effectiveAt,
        public DateTimeImmutable $recordedAt,
        public bool $bumpsAggregateVersion,
    ) {}

    public static function fromDatabaseRow(object $row): self
    {
        return new self(
            eventId: (string) $row->event_id,
            appendOrder: (int) $row->append_order,
            aggregateType: (string) $row->aggregate_type,
            aggregateId: (string) $row->aggregate_id,
            aggregateVersion: (int) $row->aggregate_version,
            eventType: (string) $row->event_type,
            schemaVersion: (int) $row->schema_version,
            payload: self::normalizeArray($row->payload ?? []),
            metadata: self::normalizeArray($row->metadata ?? []),
            parentEventId: self::nullableString($row->parent_event_id ?? null),
            releaseId: self::nullableString($row->release_id ?? null),
            operationId: self::nullableString($row->operation_id ?? null),
            correlationId: self::nullableString($row->correlation_id ?? null),
            effectiveAt: self::normalizeDateTime($row->effective_at ?? null),
            recordedAt: self::normalizeDateTime($row->recorded_at ?? null),
            bumpsAggregateVersion: (bool) ($row->bumps_aggregate_version ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function normalizeArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private static function normalizeDateTime(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'));
        }

        return (new DateTimeImmutable((string) $value, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
