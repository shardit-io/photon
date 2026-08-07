<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Exceptions;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;
use RuntimeException;

final class UnsupportedEventException extends RuntimeException
{
    public static function for(Aggregate $aggregate, Event $event, string $expectedMethod): self
    {
        return new self(sprintf(
            'Aggregate %s has no apply method "%s" for event %s.',
            $aggregate::class,
            $expectedMethod,
            $event::class,
        ));
    }

    public static function forType(string $eventType): self
    {
        return new self(sprintf(
            'Event type "%s" is not registered with EventTypeRegistry and does not resolve to an Event subclass.',
            $eventType,
        ));
    }
}
