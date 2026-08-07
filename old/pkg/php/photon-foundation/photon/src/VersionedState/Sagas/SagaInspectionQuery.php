<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use InvalidArgumentException;
use Init\Photon\VersionedState\Audit\AuditEntry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;

final class SagaInspectionQuery
{
    public function __construct(
        private readonly OrderedEventRowSource $rows,
    ) {}

    public function find(string $sagaKey): ?SagaInspectionRecord
    {
        [$eventId, $workflowClass] = $this->parseKey($sagaKey);

        $saga = SagaStartView::query()
            ->where('event_id', $eventId)
            ->where('workflow_class', $workflowClass)
            ->first();

        if (! $saga instanceof SagaStartView) {
            return null;
        }

        return new SagaInspectionRecord($saga, $this->rows->findAuditEntry($eventId));
    }

    /**
     * @return list<SagaInspectionRecord>
     */
    public function forCorrelation(string $correlationId): array
    {
        $eventIds = [];

        foreach ($this->rows->streamCorrelation($correlationId) as $event) {
            $eventIds[] = $event->eventId;
        }

        return $this->forAuditEntries($this->rows->findAuditEntries($eventIds));
    }

    /**
     * @param  iterable<AuditEntry>  $entries
     * @return list<SagaInspectionRecord>
     */
    public function forAuditEntries(iterable $entries): array
    {
        $eventsById = [];

        foreach ($entries as $entry) {
            $eventsById[(string) $entry->event_id] = $entry;
        }

        $eventIds = array_keys($eventsById);

        if ($eventIds === []) {
            return [];
        }

        return SagaStartView::query()
            ->whereIn('event_id', $eventIds)
            ->orderBy('event_id')
            ->orderBy('workflow_class')
            ->get()
            ->map(
                fn (SagaStartView $saga): SagaInspectionRecord => new SagaInspectionRecord(
                    $saga,
                    $eventsById[(string) $saga->event_id] ?? null,
                ),
            )
            ->values()
            ->all();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parseKey(string $sagaKey): array
    {
        $parts = explode('::', trim($sagaKey), 2);

        if (count($parts) !== 2) {
            throw new InvalidArgumentException('Saga key must use <event-id>::<workflow-class>.');
        }

        $eventId = trim($parts[0]);
        $workflowClass = trim($parts[1]);

        if ($eventId === '' || $workflowClass === '') {
            throw new InvalidArgumentException('Saga key must use <event-id>::<workflow-class>.');
        }

        return [$eventId, $workflowClass];
    }
}
