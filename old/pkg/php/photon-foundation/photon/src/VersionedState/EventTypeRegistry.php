<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Init\Photon\VersionedState\Exceptions\UnsupportedEventException;

/**
 * Maps the persisted `event_type` envelope string back to its FQCN.
 *
 * Convention: event_type === FQCN. The registry exists to keep the contract
 * explicit (tests register fixtures, packages register their own events) and
 * to fail loudly on unknown types instead of silently running new-up tricks
 * on arbitrary strings. Aliases (rename old → new FQCN) are supported.
 */
final class EventTypeRegistry
{
    /** @var array<string, class-string<Event>> */
    private array $map = [];

    /**
     * @param  class-string<Event>  $eventClass
     */
    public function register(string $eventClass, ?string $eventType = null): void
    {
        $type = $eventType ?? $eventClass;
        $this->map[$type] = $eventClass;
    }

    /**
     * @return class-string<Event>
     */
    public function classFor(string $eventType): string
    {
        if (isset($this->map[$eventType])) {
            return $this->map[$eventType];
        }

        if (class_exists($eventType) && is_subclass_of($eventType, Event::class)) {
            return $eventType;
        }

        throw UnsupportedEventException::forType($eventType);
    }

    public function isRegistered(string $eventType): bool
    {
        return isset($this->map[$eventType]);
    }

    /**
     * @return list<string>
     */
    public function eventTypes(): array
    {
        return array_keys($this->map);
    }

    /**
     * @return list<class-string<Event>>
     */
    public function classes(): array
    {
        return array_values($this->map);
    }
}
