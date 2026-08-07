<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Testing\CorrectionScenario;

/**
 * DSL entry-point for correction-chain tests.
 *
 *     $this->givenAggregate(ProfileAggregate::class, $id, [new ProfileCreated(…)])
 *         ->whenCorrected(new ProfileNameCorrected('Alice'), new ProfileNameDeeplyCorrected('Alicia'))
 *         ->thenLatestCorrectionWins(field: 'name', expected: 'Alicia');
 *
 * The trait resolves {@see EventStore} from the container so it can be mixed
 * into any Laravel-bootstrapped TestCase.
 */
trait InteractsWithCorrections
{
    /**
     * @param  class-string<Aggregate>  $aggregateClass  used by thenLatestCorrectionWins() to
     *                                                   replay the chain into a fresh aggregate
     *                                                   instance and read collapsed state.
     * @param  iterable<Event>  $priorEvents
     */
    protected function givenAggregate(
        string $aggregateClass,
        string $aggregateId,
        iterable $priorEvents,
        ?string $aggregateType = null,
    ): CorrectionScenario {
        /** @var EventStore $store */
        $store = app(EventStore::class);

        $type = $aggregateType ?? $this->correctionScenarioAggregateType($aggregateClass);

        foreach ($priorEvents as $event) {
            $store->append($event, $type, $aggregateId, expectedAggregateVersion: null, context: new AppendContext);
        }

        return new CorrectionScenario(
            store: $store,
            aggregateType: $type,
            aggregateClass: $aggregateClass,
            aggregateId: $aggregateId,
        );
    }

    /**
     * Default aggregate_type derivation: the aggregate's short class name in
     * snake_case, with any trailing "_aggregate" suffix stripped. Override on
     * the using class when the project pins explicit aggregate_type strings.
     *
     * @param  class-string<Aggregate>  $aggregateClass
     */
    protected function correctionScenarioAggregateType(string $aggregateClass): string
    {
        $short = (string) (strrchr($aggregateClass, '\\') ?: $aggregateClass);
        $short = ltrim($short, '\\');
        $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $short));

        return preg_replace('/_aggregate$/', '', $snake) ?? $snake;
    }
}
