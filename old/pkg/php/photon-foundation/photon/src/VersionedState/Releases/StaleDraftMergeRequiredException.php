<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class StaleDraftMergeRequiredException extends \RuntimeException
{
    public function __construct(
        public readonly StaleDraftResolution $resolution,
    ) {
        parent::__construct(sprintf(
            'Draft for [%s:%s] requires manual stale-draft resolution.',
            $resolution->aggregateType,
            $resolution->aggregateId,
        ));
    }
}
