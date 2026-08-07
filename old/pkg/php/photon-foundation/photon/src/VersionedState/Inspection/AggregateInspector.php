<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Inspection;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\TimeTravel\AggregateReconstitutor;

final class AggregateInspector
{
    public function __construct(
        private readonly AggregateRegistry $aggregates,
        private readonly AggregateReconstitutor $reconstitutor,
    ) {}

    /**
     * @return array{
     *     aggregate_type: string,
     *     aggregate_id: string,
     *     aggregate_class: class-string,
     *     version: int,
     *     state: array<string, mixed>,
     *     history: list<StoredEventEnvelope>
     * }
     */
    public function inspect(string $aggregateType, string $aggregateId): array
    {
        $aggregateClass = $this->aggregates->classFor($aggregateType);

        if ($aggregateClass === null) {
            throw UnsupportedAggregateInspectionException::forUnregisteredType($aggregateType);
        }

        if (! is_subclass_of($aggregateClass, InspectableAggregateState::class)) {
            throw UnsupportedAggregateInspectionException::forAggregateClass($aggregateType, $aggregateClass);
        }

        $reconstitution = $this->reconstitutor->reconstituteCurrent($aggregateType, $aggregateId);

        if (! $reconstitution?->aggregate instanceof InspectableAggregateState) {
            throw (new ModelNotFoundException)->setModel($aggregateClass, [$aggregateId]);
        }

        $aggregate = $reconstitution->aggregate;
        $history = $reconstitution->history;

        if ($history === []) {
            throw (new ModelNotFoundException)->setModel($aggregateClass, [$aggregateId]);
        }

        return [
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'aggregate_class' => $aggregateClass,
            'version' => $aggregate->version(),
            'state' => $aggregate->toInspectionState(),
            'history' => $history,
        ];
    }
}
