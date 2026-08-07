<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Envelope metadata carried alongside every event. Mirrors the
 * photon_events.metadata jsonb shape (ADR-0007/0008) without coupling
 * the foundational types to spatie/laravel-data.
 *
 * parentEventId models direct event lineage on a single aggregate (a "this
 * event was emitted in response to that prior event on the SAME aggregate"
 * relationship — already persisted as its own column on photon_events).
 * causationId is distinct: it models cross-command chain lineage — the id of
 * the previous event in the same command scope that caused the current event
 * to be appended. Conflating the two would either lose information or force
 * a backfill of every existing row.
 */
final class EventMetadata
{
    /**
     * @param  list<array<string, mixed>>  $inverseEvents
     * @param  list<string>  $erasedFields
     */
    public function __construct(
        ?string $parentEventId = null,
        ?string $correlationId = null,
        bool $isCorrection = false,
        bool $isInternal = false,
        ?string $legacySource = null,
        ?DateTimeImmutable $importedAt = null,
        ?string $originalRecordId = null,
        bool $isLegacy = false,
        ?string $correctsEventId = null,
        ?string $restoredFrom = null,
        ?string $commandId = null,
        ?string $causationId = null,
        ?string $actor = null,
        array $inverseEvents = [],
        ?string $bodyLocale = null,
        bool $erased = false,
        ?DateTimeImmutable $erasedAt = null,
        ?string $erasedSubject = null,
        array $erasedFields = [],
    ) {
        $this->parentEventId = $parentEventId;
        $this->correlationId = $correlationId;
        $this->isCorrection = $isCorrection;
        $this->isInternal = $isInternal;
        $this->legacySource = $legacySource;
        $this->importedAt = $importedAt;
        $this->originalRecordId = $originalRecordId;
        $this->isLegacy = $isLegacy;
        $this->correctsEventId = $correctsEventId;
        $this->restoredFrom = $restoredFrom;
        $this->commandId = $commandId;
        $this->causationId = $causationId;
        $this->actor = $actor;
        $this->inverseEvents = self::normalizeInverseEvents($inverseEvents);
        $this->bodyLocale = $bodyLocale;
        $this->erased = $erased;
        $this->erasedAt = $erasedAt;
        $this->erasedSubject = $erasedSubject;
        $this->erasedFields = self::normalizeStringList($erasedFields);
    }

    public readonly ?string $parentEventId;

    public readonly ?string $correlationId;

    public readonly bool $isCorrection;

    public readonly bool $isInternal;

    public readonly ?string $legacySource;

    public readonly ?DateTimeImmutable $importedAt;

    public readonly ?string $originalRecordId;

    public readonly bool $isLegacy;

    public readonly ?string $correctsEventId;

    public readonly ?string $restoredFrom;

    public readonly ?string $commandId;

    public readonly ?string $causationId;

    public readonly ?string $actor;

    /**
     * @var list<array<string, mixed>>
     */
    public readonly array $inverseEvents;

    public readonly ?string $bodyLocale;

    public readonly bool $erased;

    public readonly ?DateTimeImmutable $erasedAt;

    public readonly ?string $erasedSubject;

    /**
     * @var list<string>
     */
    public readonly array $erasedFields;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'parent_event_id' => $this->parentEventId,
            'correlation_id' => $this->correlationId,
            'is_correction' => $this->isCorrection,
            'is_internal' => $this->isInternal,
            'legacy_source' => $this->legacySource,
            'imported_at' => $this->formatDateTime($this->importedAt),
            'original_record_id' => $this->originalRecordId,
            'is_legacy' => $this->isLegacy,
            'corrects_event_id' => $this->correctsEventId,
            'restored_from' => $this->restoredFrom,
            'command_id' => $this->commandId,
            'causation_id' => $this->causationId,
            'actor' => $this->actor,
            'inverse_events' => $this->inverseEvents,
            'body_locale' => $this->bodyLocale,
            'erased' => $this->erased,
            'erased_at' => $this->formatDateTime($this->erasedAt),
            'erased_subject' => $this->erasedSubject,
            'erased_fields' => $this->erasedFields,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            parentEventId: self::nullableString($data['parent_event_id'] ?? null),
            correlationId: self::nullableString($data['correlation_id'] ?? null),
            isCorrection: (bool) ($data['is_correction'] ?? false),
            isInternal: (bool) ($data['is_internal'] ?? false),
            legacySource: self::nullableString($data['legacy_source'] ?? null),
            importedAt: self::nullableDateTime($data['imported_at'] ?? null),
            originalRecordId: self::nullableString($data['original_record_id'] ?? null),
            isLegacy: self::legacyFlagFromValue($data['is_legacy'] ?? false),
            correctsEventId: self::nullableString($data['corrects_event_id'] ?? null),
            restoredFrom: self::nullableString($data['restored_from'] ?? null),
            commandId: self::nullableString($data['command_id'] ?? null),
            causationId: self::nullableString($data['causation_id'] ?? null),
            actor: self::nullableString($data['actor'] ?? null),
            inverseEvents: self::normalizeInverseEvents($data['inverse_events'] ?? []),
            bodyLocale: self::nullableString($data['body_locale'] ?? null),
            erased: (bool) ($data['erased'] ?? false),
            erasedAt: self::nullableDateTime($data['erased_at'] ?? null),
            erasedSubject: self::nullableString($data['erased_subject'] ?? null),
            erasedFields: self::normalizeStringList($data['erased_fields'] ?? []),
        );
    }

    public function withBodyLocale(?string $bodyLocale): self
    {
        return new self(
            parentEventId: $this->parentEventId,
            correlationId: $this->correlationId,
            isCorrection: $this->isCorrection,
            isInternal: $this->isInternal,
            legacySource: $this->legacySource,
            importedAt: $this->importedAt,
            originalRecordId: $this->originalRecordId,
            isLegacy: $this->isLegacy,
            correctsEventId: $this->correctsEventId,
            restoredFrom: $this->restoredFrom,
            commandId: $this->commandId,
            causationId: $this->causationId,
            actor: $this->actor,
            inverseEvents: $this->inverseEvents,
            bodyLocale: $bodyLocale,
            erased: $this->erased,
            erasedAt: $this->erasedAt,
            erasedSubject: $this->erasedSubject,
            erasedFields: $this->erasedFields,
        );
    }

    public static function legacyFlagFromValue(mixed $value): bool
    {
        return $value === true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function normalizeInverseEvents(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            /** @var array<string, mixed> $entry */
            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private static function normalizeStringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $entry) {
            if (! is_scalar($entry)) {
                continue;
            }

            $item = trim((string) $entry);

            if ($item === '') {
                continue;
            }

            $normalized[$item] = true;
        }

        $values = array_keys($normalized);
        sort($values);

        return array_values($values);
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (new DateTimeImmutable((string) $value))
            ->setTimezone(new DateTimeZone('UTC'));
    }

    private function formatDateTime(?DateTimeImmutable $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');
    }
}
