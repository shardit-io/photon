<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use InvalidArgumentException;

final class ComplianceExporter
{
    public function __construct(
        private readonly AuditQuery $auditQuery,
        private readonly StoredEventHydrator $storedEventHydrator,
        private readonly Serializer $serializer,
    ) {}

    public function export(AuditCriteria $criteria, string $format): ComplianceExport
    {
        $format = strtolower(trim($format));

        if (! in_array($format, ['csv', 'json'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported audit export format [%s]. Expected csv or json.',
                $format,
            ));
        }

        if (
            $criteria->recordedFrom !== null
            && $criteria->recordedUntil !== null
            && $criteria->recordedFrom > $criteria->recordedUntil
        ) {
            throw new InvalidArgumentException('Audit export recorded-at range is invalid: --from must be earlier than or equal to --to.');
        }

        $rows = [];

        foreach (
            $this->auditQuery
                ->search($criteria)
                ->reorder()
                ->orderBy('append_order')
                ->orderBy('event_id')
                ->cursor() as $entry
        ) {
            $storedEvent = StoredEventEnvelope::fromDatabaseRow($entry);
            $event = $this->storedEventHydrator->hydrate($storedEvent);
            $rows[] = $this->buildRow($entry, $storedEvent, $event);
        }

        return match ($format) {
            'csv' => new ComplianceExport(
                filename: $this->filename($criteria, 'csv'),
                mimeType: 'text/csv; charset=UTF-8',
                contents: $this->toCsv($rows),
            ),
            'json' => new ComplianceExport(
                filename: $this->filename($criteria, 'json'),
                mimeType: 'application/json; charset=UTF-8',
                contents: (string) json_encode(
                    $rows,
                    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
            ),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRow(AuditEntry $entry, StoredEventEnvelope $storedEvent, Event $event): array
    {
        return [
            'append_order' => $storedEvent->appendOrder,
            'event_id' => $storedEvent->eventId,
            'aggregate_type' => $storedEvent->aggregateType,
            'aggregate_id' => $storedEvent->aggregateId,
            'aggregate_version' => $storedEvent->aggregateVersion,
            'event_type' => $storedEvent->eventType,
            'schema_version' => $storedEvent->schemaVersion,
            'hydrated_schema_version' => $event::schemaVersion(),
            'recorded_at' => $this->formatDateTime($storedEvent->recordedAt),
            'effective_at' => $this->formatDateTime($storedEvent->effectiveAt),
            'parent_event_id' => $storedEvent->parentEventId,
            'release_id' => $storedEvent->releaseId,
            'operation_id' => $storedEvent->operationId,
            'correlation_id' => $storedEvent->correlationId,
            'command_id' => $entry->command_id,
            'causation_id' => $entry->causation_id,
            'actor' => $entry->actor_raw,
            'is_correction' => $entry->is_correction_flag,
            'is_internal' => (bool) (($storedEvent->metadata['is_internal'] ?? false)),
            'is_legacy' => $entry->is_legacy_imported_flag,
            'corrects_event_id' => $entry->corrects_event_id,
            'restored_from' => $storedEvent->metadata['restored_from'] ?? null,
            'legacy_source' => $storedEvent->metadata['legacy_source'] ?? null,
            'imported_at' => isset($storedEvent->metadata['imported_at']) && is_string($storedEvent->metadata['imported_at'])
                ? $storedEvent->metadata['imported_at']
                : null,
            'original_record_id' => $storedEvent->metadata['original_record_id'] ?? null,
            'erased' => $entry->erased_flag,
            'erased_at' => $entry->erased_at === null ? null : $this->formatDateTime($entry->erased_at),
            'erased_subject' => $entry->erased_subject,
            'erased_fields' => $entry->erased_fields,
            'bumps_aggregate_version' => $storedEvent->bumpsAggregateVersion,
            'payload' => $this->serializer->toAuditExportPayload($event),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'w+');

        if ($handle === false) {
            throw new \RuntimeException('Unable to open a temporary stream for audit CSV export.');
        }

        $headers = [
            'append_order',
            'event_id',
            'aggregate_type',
            'aggregate_id',
            'aggregate_version',
            'event_type',
            'schema_version',
            'hydrated_schema_version',
            'recorded_at',
            'effective_at',
            'parent_event_id',
            'release_id',
            'operation_id',
            'correlation_id',
            'command_id',
            'causation_id',
            'actor',
            'is_correction',
            'is_internal',
            'is_legacy',
            'corrects_event_id',
            'restored_from',
            'legacy_source',
            'imported_at',
            'original_record_id',
            'erased',
            'erased_at',
            'erased_subject',
            'erased_fields',
            'bumps_aggregate_version',
            'payload',
        ];

        fputcsv($handle, array_map(
            static fn (string $value): string => self::sanitizeCsvCell($value),
            $headers,
        ));

        foreach ($rows as $row) {
            $rowValues = [
                $row['append_order'],
                $row['event_id'],
                $row['aggregate_type'],
                $row['aggregate_id'],
                $row['aggregate_version'],
                $row['event_type'],
                $row['schema_version'],
                $row['hydrated_schema_version'],
                $row['recorded_at'],
                $row['effective_at'],
                $row['parent_event_id'],
                $row['release_id'],
                $row['operation_id'],
                $row['correlation_id'],
                $row['command_id'],
                $row['causation_id'],
                $row['actor'],
                $row['is_correction'] ? 'true' : 'false',
                $row['is_internal'] ? 'true' : 'false',
                $row['is_legacy'] ? 'true' : 'false',
                $row['corrects_event_id'],
                $row['restored_from'],
                $row['legacy_source'],
                $row['imported_at'],
                $row['original_record_id'],
                $row['erased'] ? 'true' : 'false',
                $row['erased_at'],
                $row['erased_subject'],
                json_encode($row['erased_fields'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $row['bumps_aggregate_version'] ? 'true' : 'false',
                json_encode($row['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];

            fputcsv($handle, array_map(
                static fn (mixed $value): mixed => self::sanitizeCsvValue($value),
                $rowValues,
            ));
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        if ($contents === false) {
            throw new \RuntimeException('Unable to read the generated audit CSV export.');
        }

        return $contents;
    }

    private static function sanitizeCsvCell(string $value): string
    {
        return match (strlen($value)) {
            0 => $value,
            default => (preg_match('/^[=+\-@]/', $value) || in_array($value[0], ["\t", "\r", "\n"], true))
                ? "'{$value}"
                : $value,
        };
    }

    private static function sanitizeCsvValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return self::sanitizeCsvCell($value);
    }

    private function filename(AuditCriteria $criteria, string $format): string
    {
        $from = $criteria->recordedFrom === null ? 'start' : $criteria->recordedFrom->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis.u\Z');
        $until = $criteria->recordedUntil === null ? 'end' : $criteria->recordedUntil->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis.u\Z');

        return sprintf('photon-audit-%s-%s.%s', $from, $until, $format);
    }

    private function formatDateTime(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
