<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\VersionedState\UpcasterRegistry;

abstract class AbstractSkippedUpcasterFixture implements UpcasterFixture
{
    final public function run(UpcasterRegistry $registry): UpcasterFixtureResult
    {
        return new UpcasterFixtureResult(
            fixture: $this->name(),
            eventType: $this->eventType(),
            fromVersion: $this->fromVersion(),
            toVersion: $this->toVersion(),
            status: 'skipped',
            detail: $this->skipReason(),
        );
    }

    abstract protected function skipReason(): string;
}
