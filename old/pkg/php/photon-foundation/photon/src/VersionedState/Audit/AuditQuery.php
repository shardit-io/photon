<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Init\Photon\VersionedState\History\OrderedEventRowSource;

final class AuditQuery
{
    public function __construct(
        private readonly OrderedEventRowSource $rows,
    ) {}

    public function search(AuditCriteria $criteria): AuditSearchResult
    {
        return new AuditSearchResult($this->rows, $criteria);
    }

    /**
     * @param  string|AuditEntry  $event
     * @return array{
     *     selected: AuditEntry,
     *     parent: ?AuditEntry,
     *     parent_missing: bool,
     *     children: list<AuditEntry>,
     *     correlation: array{
     *         id: ?string,
     *         selected: ?AuditEntry,
     *         count: int,
     *         events: list<AuditEntry>,
     *         roots: list<array{
     *             event: AuditEntry,
     *             is_selected: bool,
     *             missing_causation_id: ?string,
     *             children: list<array{
     *                 event: AuditEntry,
     *                 is_selected: bool,
     *                 missing_causation_id: ?string,
     *                 children: array
     *             }>
     *         }>
     *     }
     * }
     */
    public function inspect(string|AuditEntry $event): array
    {
        $selected = $this->resolveAuditEntry($event);
        $selectedId = (string) $selected->event_id;
        $parent = $selected->causation_id === null
            ? null
            : $this->rows->findAuditEntry($selected->causation_id);

        if ($selected->correlation_id === null) {
            $children = $this->rows->findChildrenByCausationId($selectedId);
            $correlation = [
                'id' => null,
                'selected' => null,
                'count' => 0,
                'events' => [],
                'roots' => [],
            ];
        } else {
            $correlation = $this->inspectCorrelation($selected->correlation_id, $selectedId);
            $children = array_values(array_filter(
                $correlation['events'],
                static fn (AuditEntry $entry): bool => $entry->causation_id === $selectedId,
            ));
        }

        return [
            'selected' => $selected,
            'parent' => $parent,
            'parent_missing' => $selected->causation_id !== null && $parent === null,
            'children' => $children,
            'correlation' => $correlation,
        ];
    }

    /**
     * @param  string|AuditEntry  $event
     * @return array{
     *     selected: AuditEntry,
     *     anchor: ?AuditEntry,
     *     lineage: list<array{
     *         kind: 'event'|'gap',
     *         depth: int,
     *         relation: string,
     *         event?: AuditEntry,
     *         is_selected?: bool,
     *         missing_event_id?: ?string
     *     }>
     * }
     */
    public function inspectCorrectionChain(string|AuditEntry $event): array
    {
        $selected = $this->resolveAuditEntry($event);
        $aggregateEntries = $this->search(new AuditCriteria(
            aggregateType: (string) $selected->aggregate_type,
            aggregateId: (string) $selected->aggregate_id,
        ))
            ->reorder()
            ->orderBy('append_order')
            ->orderBy('event_id')
            ->get();

        /** @var array<string, AuditEntry> $entriesById */
        $entriesById = [];
        /** @var array<string, list<AuditEntry>> $correctionsByTarget */
        $correctionsByTarget = [];

        foreach ($aggregateEntries as $entry) {
            $entriesById[(string) $entry->event_id] = $entry;

            if ($entry->corrects_event_id !== null) {
                $correctionsByTarget[$entry->corrects_event_id][] = $entry;
            }
        }

        $lineage = [];
        $selectedId = (string) $selected->event_id;
        $cursor = $selected;
        $anchor = $selected;
        $missingAnchorId = null;
        $ancestorDepth = 0;

        while ($cursor->corrects_event_id !== null) {
            $next = $entriesById[$cursor->corrects_event_id] ?? $this->rows->findAuditEntry($cursor->corrects_event_id);

            if (! $next instanceof AuditEntry) {
                $missingAnchorId = $cursor->corrects_event_id;
                $anchor = null;

                break;
            }

            $anchor = $next;
            $cursor = $next;
            $ancestorDepth++;
        }

        if ($missingAnchorId !== null) {
            $lineage[] = [
                'kind' => 'gap',
                'depth' => 0,
                'relation' => 'missing_target',
                'missing_event_id' => $missingAnchorId,
            ];
            $this->appendCorrectionNode(
                lineage: $lineage,
                entry: $selected,
                selectedId: $selectedId,
                correctionsByTarget: $correctionsByTarget,
                depth: 1,
                relation: 'selected',
            );
        } elseif ($anchor instanceof AuditEntry) {
            $this->appendCorrectionNode(
                lineage: $lineage,
                entry: $anchor,
                selectedId: $selectedId,
                correctionsByTarget: $correctionsByTarget,
                depth: 0,
                relation: $ancestorDepth === 0 ? 'selected' : 'anchor',
            );
        }

        return [
            'selected' => $selected,
            'anchor' => $anchor,
            'lineage' => $lineage,
        ];
    }

    /**
     * @return array{
     *     id: ?string,
     *     selected: ?AuditEntry,
     *     count: int,
     *     events: list<AuditEntry>,
     *     roots: list<array{
     *         event: AuditEntry,
     *         is_selected: bool,
     *         missing_causation_id: ?string,
     *         children: array
     *     }>
     * }
     */
    public function inspectCorrelation(string $correlationId, ?string $selectedEventId = null): array
    {
        $correlationId = $this->normalized($correlationId);

        if ($correlationId === null) {
            return [
                'id' => null,
                'selected' => null,
                'count' => 0,
                'events' => [],
                'roots' => [],
            ];
        }

        $entries = $this->search(new AuditCriteria(correlationId: $correlationId))
            ->reorder()
            ->orderBy('append_order')
            ->orderBy('event_id')
            ->get();
        $selected = $selectedEventId === null
            ? null
            : $entries->first(fn (AuditEntry $entry): bool => (string) $entry->event_id === $selectedEventId);

        return [
            'id' => $correlationId,
            'selected' => $selected,
            'count' => $entries->count(),
            'events' => $entries->values()->all(),
            'roots' => $this->buildCorrelationTree($entries, $selectedEventId),
        ];
    }

    /**
     * @param  Collection<int, AuditEntry>  $entries
     * @return list<array{
     *     event: AuditEntry,
     *     is_selected: bool,
     *     missing_causation_id: ?string,
     *     children: array
     * }>
     */
    private function buildCorrelationTree(Collection $entries, ?string $selectedEventId): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        /** @var array<string, AuditEntry> $eventsById */
        $eventsById = [];

        foreach ($entries as $entry) {
            $eventsById[(string) $entry->event_id] = $entry;
        }

        /** @var array<string, list<string>> $childrenByParent */
        $childrenByParent = [];
        /** @var list<string> $rootIds */
        $rootIds = [];
        /** @var array<string, ?string> $missingCausationIds */
        $missingCausationIds = [];

        foreach ($entries as $entry) {
            $eventId = (string) $entry->event_id;
            $causationId = $entry->causation_id;

            if ($causationId !== null && isset($eventsById[$causationId])) {
                $childrenByParent[$causationId][] = $eventId;
                $missingCausationIds[$eventId] = null;

                continue;
            }

            $rootIds[] = $eventId;
            $missingCausationIds[$eventId] = $causationId;
        }

        return array_map(
            fn (string $eventId): array => $this->buildCorrelationNode(
                eventId: $eventId,
                eventsById: $eventsById,
                childrenByParent: $childrenByParent,
                missingCausationIds: $missingCausationIds,
                selectedEventId: $selectedEventId,
            ),
            $rootIds,
        );
    }

    /**
     * @param  array<string, AuditEntry>  $eventsById
     * @param  array<string, list<string>>  $childrenByParent
     * @param  array<string, ?string>  $missingCausationIds
     * @return array{
     *     event: AuditEntry,
     *     is_selected: bool,
     *     missing_causation_id: ?string,
     *     children: list<array{
     *         event: AuditEntry,
     *         is_selected: bool,
     *         missing_causation_id: ?string,
     *         children: array
     *     }>
     * }
     */
    private function buildCorrelationNode(
        string $eventId,
        array $eventsById,
        array $childrenByParent,
        array $missingCausationIds,
        ?string $selectedEventId,
    ): array {
        return [
            'event' => $eventsById[$eventId],
            'is_selected' => $selectedEventId !== null && $eventId === $selectedEventId,
            'missing_causation_id' => $missingCausationIds[$eventId] ?? null,
            'children' => array_map(
                fn (string $childId): array => $this->buildCorrelationNode(
                    eventId: $childId,
                    eventsById: $eventsById,
                    childrenByParent: $childrenByParent,
                    missingCausationIds: $missingCausationIds,
                    selectedEventId: $selectedEventId,
                ),
                $childrenByParent[$eventId] ?? [],
            ),
        ];
    }

    /**
     * @param  string|AuditEntry  $event
     */
    private function resolveAuditEntry(string|AuditEntry $event): AuditEntry
    {
        $selected = $event instanceof AuditEntry
            ? $event
            : $this->rows->findAuditEntry($event);

        if (! $selected instanceof AuditEntry) {
            throw (new ModelNotFoundException)->setModel(AuditEntry::class, [$event]);
        }

        return $selected;
    }

    /**
     * @param  list<array{
     *     kind: 'event'|'gap',
     *     depth: int,
     *     relation: string,
     *     event?: AuditEntry,
     *     is_selected?: bool,
     *     missing_event_id?: ?string
     * }>  $lineage
     * @param  array<string, list<AuditEntry>>  $correctionsByTarget
     */
    private function appendCorrectionNode(
        array &$lineage,
        AuditEntry $entry,
        string $selectedId,
        array $correctionsByTarget,
        int $depth,
        string $relation,
    ): void {
        $lineage[] = [
            'kind' => 'event',
            'depth' => $depth,
            'relation' => $relation,
            'event' => $entry,
            'is_selected' => (string) $entry->event_id === $selectedId,
        ];

        foreach ($correctionsByTarget[(string) $entry->event_id] ?? [] as $correction) {
            $this->appendCorrectionNode(
                lineage: $lineage,
                entry: $correction,
                selectedId: $selectedId,
                correctionsByTarget: $correctionsByTarget,
                depth: $depth + 1,
                relation: 'correction',
            );
        }
    }

    private function normalized(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
