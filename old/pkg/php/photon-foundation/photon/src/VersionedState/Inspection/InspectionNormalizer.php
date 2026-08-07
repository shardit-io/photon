<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Inspection;

use DateTimeInterface;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\Sagas\SagaInspectionRecord;
use Init\Photon\VersionedState\StoredEventEnvelope;

final class InspectionNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public function auditEntry(AuditEntry $entry): array
    {
        return [
            'event_id' => (string) $entry->event_id,
            'append_order' => (int) $entry->append_order,
            'aggregate_type' => (string) $entry->aggregate_type,
            'aggregate_id' => (string) $entry->aggregate_id,
            'aggregate_version' => (int) $entry->aggregate_version,
            'event_type' => (string) $entry->event_type,
            'schema_version' => (int) $entry->schema_version,
            'payload' => is_array($entry->payload) ? $entry->payload : [],
            'metadata' => is_array($entry->metadata) ? $entry->metadata : [],
            'parent_event_id' => $this->stringOrNull($entry->parent_event_id),
            'release_id' => $this->stringOrNull($entry->release_id),
            'operation_id' => $this->stringOrNull($entry->operation_id),
            'correlation_id' => $this->stringOrNull($entry->correlation_id),
            'command_id' => $entry->command_id,
            'causation_id' => $entry->causation_id,
            'actor_display' => $entry->actor_display,
            'actor_raw' => $entry->actor_raw,
            'actor_type' => $entry->actor_type,
            'actor_id' => $entry->actor_id,
            'actor_label' => $entry->actor_label,
            'is_correction' => $entry->is_correction_flag,
            'is_legacy_imported' => $entry->is_legacy_imported_flag,
            'corrects_event_id' => $entry->corrects_event_id,
            'effective_at' => $this->formatDateTime($entry->effective_at),
            'recorded_at' => $this->formatDateTime($entry->recorded_at),
            'bumps_aggregate_version' => (bool) $entry->bumps_aggregate_version,
        ];
    }

    /**
     * @param  array{
     *      event: AuditEntry,
     *      is_selected: bool,
     *      missing_causation_id: ?string,
     *      children: array
     *  }  $node
     * @return array<string, mixed>
     */
    public function correlationNode(array $node): array
    {
        return [
            'event' => $this->auditEntry($node['event']),
            'is_selected' => (bool) $node['is_selected'],
            'missing_causation_id' => $this->stringOrNull($node['missing_causation_id'] ?? null),
            'children' => array_map(
                fn (array $child): array => $this->correlationNode($child),
                $node['children'],
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function storedEventEnvelope(StoredEventEnvelope $event): array
    {
        return [
            'event_id' => $event->eventId,
            'append_order' => $event->appendOrder,
            'aggregate_type' => $event->aggregateType,
            'aggregate_id' => $event->aggregateId,
            'aggregate_version' => $event->aggregateVersion,
            'event_type' => $event->eventType,
            'schema_version' => $event->schemaVersion,
            'payload' => $event->payload,
            'metadata' => $event->metadata,
            'parent_event_id' => $event->parentEventId,
            'release_id' => $event->releaseId,
            'operation_id' => $event->operationId,
            'correlation_id' => $event->correlationId,
            'command_id' => $this->metadataString($event->metadata, 'command_id'),
            'causation_id' => $this->metadataString($event->metadata, 'causation_id'),
            'effective_at' => $this->formatDateTime($event->effectiveAt),
            'recorded_at' => $this->formatDateTime($event->recordedAt),
            'bumps_aggregate_version' => $event->bumpsAggregateVersion,
        ];
    }

    /**
     * @param  array{kind: string, depth: int, relation: string, event?: AuditEntry, is_selected?: bool, missing_event_id?: ?string}  $node
     * @return array<string, mixed>
     */
    public function correctionLineageNode(array $node): array
    {
        if (($node['kind'] ?? null) === 'gap') {
            return [
                'kind' => 'gap',
                'depth' => (int) $node['depth'],
                'relation' => (string) $node['relation'],
                'missing_event_id' => $this->stringOrNull($node['missing_event_id'] ?? null),
            ];
        }

        return [
            'kind' => 'event',
            'depth' => (int) $node['depth'],
            'relation' => (string) $node['relation'],
            'is_selected' => (bool) ($node['is_selected'] ?? false),
            'event' => $this->auditEntry($node['event']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sagaRecord(SagaInspectionRecord $record): array
    {
        $saga = $record->saga;

        return [
            'saga_key' => (string) $saga->getKey(),
            'event_id' => (string) $saga->event_id,
            'event_type' => (string) $saga->event_type,
            'aggregate_type' => (string) $saga->aggregate_type,
            'aggregate_id' => (string) $saga->aggregate_id,
            'aggregate_version' => (int) $saga->aggregate_version,
            'workflow_class' => (string) $saga->workflow_class,
            'status' => (string) $saga->status,
            'retry_count' => (int) $saga->retry_count,
            'failure_message' => $this->stringOrNull($saga->failure_message),
            'last_attempted_at' => $this->formatDateTime($saga->last_attempted_at),
            'started_at' => $this->formatDateTime($saga->started_at),
            'terminal_at' => $this->formatDateTime($saga->terminal_at),
            'started_workflow_id' => $this->stringOrNull($saga->started_workflow_id),
            'started_run_id' => $this->stringOrNull($saga->started_run_id),
            'task_queue' => $this->stringOrNull($saga->task_queue),
            'temporal_web_url' => $saga->temporalWebUrl(),
            'correlation_id' => $record->startEvent?->correlation_id,
            'start_event_missing' => $record->startEvent === null,
            'start_event' => $record->startEvent instanceof AuditEntry
                ? $this->auditEntry($record->startEvent)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reference(?Reference $reference): ?array
    {
        if (! $reference instanceof Reference) {
            return null;
        }

        return [
            'reference_id' => $reference->referenceId,
            'source_aggregate_type' => $reference->sourceAggregateType,
            'source_aggregate_id' => $reference->sourceAggregateId,
            'target_aggregate_type' => $reference->targetAggregateType,
            'target_aggregate_id' => $reference->targetAggregateId,
            'binding' => $reference->binding->toArray(),
        ];
    }

    private function formatDateTime(mixed $value): ?string
    {
        if (! $value instanceof DateTimeInterface) {
            return null;
        }

        return $value->format('Y-m-d\\TH:i:s.uP');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metadataString(array $metadata, string $key): ?string
    {
        return $this->stringOrNull($metadata[$key] ?? null);
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
