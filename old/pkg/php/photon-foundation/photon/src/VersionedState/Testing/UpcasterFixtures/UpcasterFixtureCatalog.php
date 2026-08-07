<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use InvalidArgumentException;

final class UpcasterFixtureCatalog
{
    /** @var array<string, UpcasterFixture> */
    private array $fixtures = [];

    public function register(UpcasterFixture $fixture): void
    {
        $name = trim($fixture->name());

        if ($name === '') {
            throw new InvalidArgumentException('Upcaster fixture names must be non-empty.');
        }

        if (isset($this->fixtures[$name])) {
            throw new InvalidArgumentException(sprintf(
                'Duplicate upcaster fixture [%s] is already registered.',
                $name,
            ));
        }

        $this->fixtures[$name] = $fixture;
    }

    /**
     * @return list<UpcasterFixture>
     */
    public function all(): array
    {
        return array_values($this->fixtures);
    }

    /**
     * @param  list<string>  $names
     * @return list<UpcasterFixture>
     */
    public function named(array $names): array
    {
        $resolved = [];

        foreach ($names as $name) {
            $normalized = trim($name);

            if ($normalized === '') {
                continue;
            }

            $fixture = $this->fixtures[$normalized] ?? null;

            if (! $fixture instanceof UpcasterFixture) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown upcaster fixture [%s].',
                    $normalized,
                ));
            }

            $resolved[] = $fixture;
        }

        return $resolved;
    }
}
