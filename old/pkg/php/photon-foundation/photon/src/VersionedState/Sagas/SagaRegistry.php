<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventTypeRegistry;

final class SagaRegistry
{
    /** @var array<class-string<Saga>, true> */
    private array $workflowClasses = [];

    /** @var array<string, list<class-string<Saga>>> */
    private array $workflowsByEventType = [];

    public function __construct(
        private readonly EventTypeRegistry $eventTypes,
    ) {}

    /**
     * @param  class-string<Saga>  $workflowClass
     * @param  class-string<Event>|string|null  $startsOnEvent
     */
    public function register(string $workflowClass, ?string $startsOnEvent = null): void
    {
        if (! is_a($workflowClass, Saga::class, true)) {
            throw new \InvalidArgumentException(sprintf(
                'SagaRegistry can register only %s subclasses, got [%s].',
                Saga::class,
                $workflowClass,
            ));
        }

        if (isset($this->workflowClasses[$workflowClass])) {
            throw new \LogicException(sprintf(
                'Saga workflow [%s] is already registered.',
                $workflowClass,
            ));
        }

        $this->workflowClasses[$workflowClass] = true;

        if ($startsOnEvent === null) {
            return;
        }

        $eventType = $this->normalizeEventType($startsOnEvent);
        $this->workflowsByEventType[$eventType] ??= [];
        $this->workflowsByEventType[$eventType][] = $workflowClass;
    }

    /**
     * @return list<class-string<Saga>>
     */
    public function workflowClasses(): array
    {
        return array_keys($this->workflowClasses);
    }

    /**
     * @param  class-string<Saga>  $workflowClass
     */
    public function hasWorkflowClass(string $workflowClass): bool
    {
        return isset($this->workflowClasses[$workflowClass]);
    }

    /**
     * @return class-string<Saga>|null
     */
    public function workflowForStartEvent(string $eventType): ?string
    {
        return $this->workflowClassesForStartEvent($eventType)[0] ?? null;
    }

    /**
     * @return list<class-string<Saga>>
     */
    public function workflowClassesForStartEvent(string $eventType): array
    {
        return $this->workflowsByEventType[$this->normalizeEventType($eventType)] ?? [];
    }

    /**
     * @param  class-string<Event>|string  $eventType
     */
    private function normalizeEventType(string $eventType): string
    {
        if (is_a($eventType, Event::class, true)) {
            return $eventType;
        }

        if ($this->eventTypes->isRegistered($eventType)) {
            return $this->eventTypes->classFor($eventType);
        }

        return $eventType;
    }
}
