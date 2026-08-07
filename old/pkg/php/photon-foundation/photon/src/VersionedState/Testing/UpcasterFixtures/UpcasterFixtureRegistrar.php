<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class UpcasterFixtureRegistrar
{
    public function __construct(
        private readonly Container $app,
        private readonly UpcasterFixtureCatalog $catalog,
    ) {}

    /**
     * @param  list<class-string>  $fixtureClasses
     */
    public function registerConfigured(array $fixtureClasses): void
    {
        foreach ($fixtureClasses as $fixtureClass) {
            $normalizedClass = trim((string) $fixtureClass);

            if ($normalizedClass === '') {
                throw new InvalidArgumentException('Configured upcaster fixture class names must be non-empty strings.');
            }

            $fixture = $this->app->make($normalizedClass);

            if (! $fixture instanceof UpcasterFixture) {
                throw new InvalidArgumentException(sprintf(
                    'Configured upcaster fixture [%s] must implement %s.',
                    $normalizedClass,
                    UpcasterFixture::class,
                ));
            }

            $this->catalog->register($fixture);
        }
    }
}
