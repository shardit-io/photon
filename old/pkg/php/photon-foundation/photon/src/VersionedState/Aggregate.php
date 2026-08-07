<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Init\Photon\VersionedState\Exceptions\UnsupportedEventException;

/**
 * Aggregate base. Subclasses implement `applyXxx(XxxEvent $event)` methods —
 * one per event short class name. The version counter advances after each
 * applied event UNLESS the event implements DoesNotIncrementAggregateVersion
 * (CorrectionEvent, InternalEvent, CRDT-body events — ADR-0008).
 */
abstract class Aggregate
{
    protected int $version = 0;

    public function version(): int
    {
        return $this->version;
    }

    public function apply(Event $event): void
    {
        // Framework events that ride this aggregate's stream but carry no aggregate
        // state (e.g. the release-composition remove tombstone) are skipped during
        // replay, so every aggregate type need not declare a no-op apply method for
        // them. They never advance the version (they also implement
        // DoesNotIncrementAggregateVersion).
        if ($event instanceof IgnoredByAggregateReplay) {
            return;
        }

        $method = 'apply'.self::shortName($event);

        if (! method_exists($this, $method)) {
            throw UnsupportedEventException::for($this, $event, $method);
        }

        $this->{$method}($event);

        if (! $event instanceof DoesNotIncrementAggregateVersion) {
            $this->version++;
        }
    }

    private static function shortName(Event $event): string
    {
        $class = $event::class;
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }
}
