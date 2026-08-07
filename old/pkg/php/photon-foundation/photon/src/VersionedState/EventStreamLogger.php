<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Pure formatter that pretty-prints a sequence of persisted events as a
 * causation tree grouped by command_id.
 *
 * Accepts any iterable of items exposing the fields used by the audit log:
 *   - id        / event_id
 *   - type      / event_type
 *   - command   / command_id   (in metadata or top-level)
 *   - causation / causation_id (in metadata or top-level)
 *
 * Items may be persisted DB rows (objects), associative arrays, or hydrated
 * Event instances — see resolveItem() for the union shape. The formatter is
 * intentionally I/O-free so the audit-UI slice (Phase 13.2/13.7) can reuse
 * it directly over either query results or in-memory event lists.
 */
final class EventStreamLogger
{
    /**
     * @param  iterable<mixed>  $events
     */
    public function render(iterable $events): string
    {
        $items = [];

        foreach ($events as $event) {
            $items[] = $this->resolveItem($event);
        }

        if ($items === []) {
            return '';
        }

        /** @var array<string, list<int>> $byCommand */
        $byCommand = [];
        $commandOrder = [];

        foreach ($items as $i => $item) {
            $commandKey = $item['command_id'] ?? '(no-command)';

            if (! isset($byCommand[$commandKey])) {
                $byCommand[$commandKey] = [];
                $commandOrder[] = $commandKey;
            }

            $byCommand[$commandKey][] = $i;
        }

        $lines = [];

        foreach ($commandOrder as $commandKey) {
            $lines[] = '[cmd '.$commandKey.']';

            $indices = $byCommand[$commandKey];
            $idsInGroup = array_flip(array_map(static fn (int $i): string => $items[$i]['event_id'], $indices));

            /** @var array<string, list<int>> $childrenByCausation */
            $childrenByCausation = [];
            $roots = [];

            foreach ($indices as $i) {
                $cause = $items[$i]['causation_id'];

                if ($cause !== null && isset($idsInGroup[$cause])) {
                    $childrenByCausation[$cause][] = $i;
                } else {
                    $roots[] = $i;
                }
            }

            foreach ($roots as $rootIndex) {
                $this->appendNode($lines, $items, $childrenByCausation, $rootIndex, 1);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<string>  $lines
     * @param  list<array{event_id: string, event_type: string, command_id: ?string, causation_id: ?string}>  $items
     * @param  array<string, list<int>>  $childrenByCausation
     */
    private function appendNode(array &$lines, array $items, array $childrenByCausation, int $index, int $depth): void
    {
        $item = $items[$index];
        $indent = str_repeat('  ', $depth);
        $caused = $item['causation_id'] !== null ? ' (caused by '.$item['causation_id'].')' : '';

        $lines[] = $indent.$item['event_type'].'#'.$item['event_id'].$caused;

        $children = $childrenByCausation[$item['event_id']] ?? [];

        foreach ($children as $childIndex) {
            $this->appendNode($lines, $items, $childrenByCausation, $childIndex, $depth + 1);
        }
    }

    /**
     * @return array{event_id: string, event_type: string, command_id: ?string, causation_id: ?string}
     */
    private function resolveItem(mixed $event): array
    {
        if ($event instanceof Event) {
            return [
                'event_id' => $event->eventId,
                'event_type' => $event::class,
                'command_id' => $event->metadata->commandId,
                'causation_id' => $event->metadata->causationId,
            ];
        }

        if (is_array($event)) {
            return $this->fromAssoc($event);
        }

        if (is_object($event)) {
            return $this->fromAssoc(get_object_vars($event));
        }

        return [
            'event_id' => '',
            'event_type' => '(unknown)',
            'command_id' => null,
            'causation_id' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{event_id: string, event_type: string, command_id: ?string, causation_id: ?string}
     */
    private function fromAssoc(array $row): array
    {
        $metadata = $row['metadata'] ?? null;

        if (is_string($metadata)) {
            /** @var array<string, mixed>|null $decoded */
            $decoded = json_decode($metadata, true);
            $metadata = is_array($decoded) ? $decoded : null;
        }

        $commandId = $row['command_id']
            ?? (is_array($metadata) ? ($metadata['command_id'] ?? null) : null);
        $causationId = $row['causation_id']
            ?? (is_array($metadata) ? ($metadata['causation_id'] ?? null) : null);

        return [
            'event_id' => (string) ($row['event_id'] ?? $row['id'] ?? ''),
            'event_type' => (string) ($row['event_type'] ?? $row['type'] ?? '(unknown)'),
            'command_id' => $commandId === null ? null : (string) $commandId,
            'causation_id' => $causationId === null ? null : (string) $causationId,
        ];
    }
}
