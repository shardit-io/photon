<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;

final class OperationInverseRegistry
{
    /** @var list<ResolvesOperationInverses> */
    private array $resolvers = [];

    public function register(ResolvesOperationInverses $resolver): void
    {
        $this->resolvers[] = $resolver;
    }

    public function supports(string $aggregateType, Event $event): bool
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($aggregateType, $event)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<InverseEventDescriptor>
     */
    public function describe(
        string $aggregateType,
        string $aggregateId,
        Event $event,
        ?Aggregate $before,
        int $sourceAggregateVersion,
    ): array {
        foreach ($this->resolvers as $resolver) {
            if (! $resolver->supports($aggregateType, $event)) {
                continue;
            }

            return $resolver->describe($aggregateType, $aggregateId, $event, $before, $sourceAggregateVersion);
        }

        return [];
    }
}
