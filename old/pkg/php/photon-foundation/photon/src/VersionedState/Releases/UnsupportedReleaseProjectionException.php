<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class UnsupportedReleaseProjectionException extends \RuntimeException
{
    public static function forAggregateType(string $aggregateType): self
    {
        return new self(sprintf(
            'Aggregate type [%s] is not registered for release preview projection.',
            $aggregateType,
        ));
    }
}
