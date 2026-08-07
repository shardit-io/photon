<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Inspection;

use InvalidArgumentException;

final class UnsupportedAggregateInspectionException extends InvalidArgumentException
{
    public static function forUnregisteredType(string $aggregateType): self
    {
        return new self(sprintf(
            'Aggregate type [%s] is not registered for inspection.',
            $aggregateType,
        ));
    }

    /**
     * @param  class-string  $aggregateClass
     */
    public static function forAggregateClass(string $aggregateType, string $aggregateClass): self
    {
        return new self(sprintf(
            'Aggregate type [%s] resolves to [%s], which does not expose structured inspection state.',
            $aggregateType,
            $aggregateClass,
        ));
    }
}
