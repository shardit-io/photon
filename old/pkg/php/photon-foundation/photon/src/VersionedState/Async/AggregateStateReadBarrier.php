<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Context;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;

final class AggregateStateReadBarrier implements ReadBarrier
{
    private readonly ConnectionInterface $db;

    private readonly string $surfaceName;

    /** @var class-string<Model> */
    private readonly string $modelClass;

    /** @var list<class-string<AsyncProjector>>|null */
    private readonly ?array $relevantProjectors;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<class-string<AsyncProjector>>|null  $relevantProjectors
     */
    public function __construct(
        ConnectionInterface $db,
        string $surfaceName,
        string $modelClass,
        ?array $relevantProjectors = null,
    ) {
        $this->db = $db;
        $this->surfaceName = $surfaceName;
        $this->modelClass = $modelClass;
        $this->relevantProjectors = $relevantProjectors === null
            ? null
            : array_values(array_unique(array_map('strval', $relevantProjectors)));
    }

    public function surface(): string
    {
        return $this->surfaceName;
    }

    /** @phpstan-impure */
    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        $context = $this->normalizeSubject($subject);
        $eventRow = $this->eventRow($lastRecordedEventId);

        if ($eventRow === null) {
            return false;
        }

        if ((string) $eventRow->aggregate_id !== $context['id']) {
            return false;
        }

        if (
            $this->hasScopedAsyncProjectors()
            && $this->hasDeadLetteredRowsForAggregate(
                $context['id'],
                (int) $eventRow->append_order,
            )
        ) {
            return false;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $this->modelClass;
        $record = $modelClass::query()->find($context['id']);
        if ($record instanceof Model) {
            Context::add('photon.ryW.record:' . $context['id'], $record);
        }

        if ($context['expect_deleted']) {
            return $record === null;
        }

        if (! $record instanceof Model) {
            return false;
        }

        if ($this->recordSatisfiesEvent($record, $eventRow)) {
            return true;
        }

        return $this->pendingProjectorsForAggregate(
            $context['id'],
            (int) $eventRow->append_order,
        ) === [];
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void
    {
        $context = $this->normalizeSubject($subject);
        $eventRow = $this->eventRow($lastRecordedEventId);

        if (
            $eventRow === null
            || (string) $eventRow->aggregate_id !== $context['id']
        ) {
            throw ReadModelBarrierUnsatisfiedException::forSurface($this->surface(), $lastRecordedEventId);
        }

        if ($this->hasSatisfied($context, $lastRecordedEventId)) {
            return;
        }

        $projectors = $this->pendingProjectorsForAggregate(
            $context['id'],
            (int) $eventRow->append_order,
        );

        if ($projectors !== []) {
            app(OutboxWorker::class)->runForProjectors(
                $projectors,
                $lastRecordedEventId,
                aggregateIds: [$context['id']],
            );
        }

        if ($this->hasSatisfied($context, $lastRecordedEventId)) {
            return;
        }

        throw ReadModelBarrierUnsatisfiedException::forSurface($this->surface(), $lastRecordedEventId);
    }

    /** @return array{id:string, expect_deleted:bool} */
    private function normalizeSubject(mixed $subject): array
    {
        if (! is_array($subject)) {
            throw new \InvalidArgumentException(sprintf(
                'Surface [%s] expects an array subject with [id, expect_deleted?].',
                $this->surface(),
            ));
        }

        $id = isset($subject['id']) ? trim((string) $subject['id']) : '';

        if ($id === '') {
            throw new \InvalidArgumentException(sprintf(
                'Surface [%s] requires a non-empty [id] subject value.',
                $this->surface(),
            ));
        }

        return [
            'id' => $id,
            'expect_deleted' => (bool) ($subject['expect_deleted'] ?? false),
        ];
    }

    private function aggregateVersionForRecord(Model $record): ?int
    {
        foreach (['current_aggregate_version', 'draft_aggregate_version', 'version', 'aggregate_version'] as $column) {
            $value = $record->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return null;
    }

    private function recordSatisfiesEvent(Model $record, object $eventRow): bool
    {
        $recordVersion = $this->aggregateVersionForRecord($record);
        $recordedAt = $this->normalizeTimestamp($eventRow->recorded_at ?? null);
        $projectionTimestamp = $this->projectionTimestamp($record);
        $bumpsAggregateVersion = (bool) ($eventRow->bumps_aggregate_version ?? false);

        if ($bumpsAggregateVersion && $recordVersion !== null) {
            return $recordVersion >= (int) $eventRow->aggregate_version;
        }

        if ($projectionTimestamp !== null && $recordedAt !== null) {
            return $projectionTimestamp >= $recordedAt;
        }

        return $recordVersion !== null
            && $recordVersion >= (int) $eventRow->aggregate_version;
    }

    private function projectionTimestamp(Model $record): ?DateTimeImmutable
    {
        foreach (['updated_at', 'created_at'] as $column) {
            $timestamp = $this->normalizeTimestamp($record->getAttribute($column));

            if ($timestamp !== null) {
                return $timestamp;
            }
        }

        return null;
    }

    private function normalizeTimestamp(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'));
        }

        $timestamp = is_string($value) ? trim($value) : '';

        if ($timestamp === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($timestamp))
                ->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function eventRow(string $lastRecordedEventId): ?object
    {
        if ($this->hasScopedAsyncProjectors()) {
            $row = $this->db->table('event_outbox as outbox')
                ->join('photon_event_write_guards as guards', 'guards.event_id', '=', 'outbox.event_id')
                ->where('outbox.event_id', $lastRecordedEventId)
                ->whereIn('outbox.projector', $this->relevantProjectors)
                ->orderBy('outbox.id')
                ->first([
                    'outbox.aggregate_id',
                    'outbox.aggregate_version',
                    'outbox.append_order',
                    'outbox.recorded_at',
                    'guards.bumps_aggregate_version',
                    'guards.guard_aggregate_type',
                    'guards.guard_aggregate_id',
                    'guards.guard_aggregate_version',
                ]);

            if ($row !== null) {
                $this->assertValidGuardRow($row, $lastRecordedEventId);

                return $row;
            }
        }

        return $this->db->table('photon_events')
            ->where('event_id', $lastRecordedEventId)
            ->first([
                'aggregate_id',
                'aggregate_version',
                'append_order',
                'recorded_at',
                'bumps_aggregate_version',
            ]);
    }

    private function assertValidGuardRow(object $row, string $eventId): void
    {
        $guardAggregateType = $this->nullableString($row->guard_aggregate_type ?? null);
        $guardAggregateId = $this->nullableString($row->guard_aggregate_id ?? null);
        $guardAggregateVersion = is_numeric($row->guard_aggregate_version ?? null)
            ? (int) $row->guard_aggregate_version
            : null;
        $hasAnyGuardValue = $guardAggregateType !== null
            || $guardAggregateId !== null
            || $guardAggregateVersion !== null;
        $hasCompleteGuardTriplet = $guardAggregateType !== null
            && $guardAggregateId !== null
            && $guardAggregateVersion !== null;
        $bumpsAggregateVersion = (bool) ($row->bumps_aggregate_version ?? false);

        if ($bumpsAggregateVersion && ! $hasCompleteGuardTriplet) {
            throw new \LogicException(sprintf(
                'Guard row for event [%s] is malformed: version-bumping rows require a fully populated guard triplet.',
                $eventId,
            ));
        }

        if (! $bumpsAggregateVersion && $hasAnyGuardValue) {
            throw new \LogicException(sprintf(
                'Guard row for event [%s] is malformed: non-bumping rows must keep the guard triplet null.',
                $eventId,
            ));
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @return list<class-string<AsyncProjector>>
     */
    private function pendingProjectorsForAggregate(string $aggregateId, int $maxAppendOrder): array
    {
        if ($this->hasExplicitlyNoAsyncProjectors()) {
            return [];
        }

        $query = $this->db->table('event_outbox')
            ->where('aggregate_id', $aggregateId)
            ->where('append_order', '<=', $maxAppendOrder)
            ->whereNull('processed_at');

        if ($this->hasScopedAsyncProjectors()) {
            $query->whereIn('projector', $this->relevantProjectors);
        }

        return array_values(array_filter(
            array_unique(
                array_map(
                    'strval',
                    $query
                        ->distinct()
                        ->pluck('projector')
                        ->all(),
                ),
            ),
            static fn (string $projector): bool => $projector !== '',
        ));
    }

    private function hasDeadLetteredRowsForAggregate(string $aggregateId, int $maxAppendOrder): bool
    {
        if (! $this->hasScopedAsyncProjectors()) {
            return false;
        }

        return $this->db->table('event_outbox')
            ->where('aggregate_id', $aggregateId)
            ->where('append_order', '<=', $maxAppendOrder)
            ->whereNotNull('dead_lettered_at')
            ->whereIn('projector', $this->relevantProjectors)
            ->exists();
    }

    private function hasScopedAsyncProjectors(): bool
    {
        return $this->relevantProjectors !== null && $this->relevantProjectors !== [];
    }

    private function hasExplicitlyNoAsyncProjectors(): bool
    {
        return $this->relevantProjectors === [];
    }
}
