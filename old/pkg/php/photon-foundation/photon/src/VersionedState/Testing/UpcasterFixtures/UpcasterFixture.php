<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\VersionedState\UpcasterRegistry;

interface UpcasterFixture
{
    public function name(): string;

    public function eventType(): string;

    public function fromVersion(): int;

    public function toVersion(): int;

    public function run(UpcasterRegistry $registry): UpcasterFixtureResult;
}
