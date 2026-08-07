<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\VersionedState\UpcasterRegistry;

final class UpcasterFixtureRunner
{
    public function __construct(
        private readonly UpcasterFixtureCatalog $catalog,
        private readonly UpcasterRegistry $registry,
    ) {}

    /**
     * @param  list<string>  $fixtures
     * @return list<UpcasterFixtureResult>
     */
    public function run(array $fixtures = []): array
    {
        $selected = $fixtures === []
            ? $this->catalog->all()
            : $this->catalog->named($fixtures);

        return array_map(
            fn (UpcasterFixture $fixture): UpcasterFixtureResult => $fixture->run($this->registry),
            $selected,
        );
    }
}
