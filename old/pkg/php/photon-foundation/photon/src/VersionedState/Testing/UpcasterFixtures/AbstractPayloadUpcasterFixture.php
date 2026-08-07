<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\VersionedState\UpcasterRegistry;

abstract class AbstractPayloadUpcasterFixture implements UpcasterFixture
{
    final public function run(UpcasterRegistry $registry): UpcasterFixtureResult
    {
        try {
            $actual = $registry->upcast(
                $this->eventType(),
                $this->input(),
                $this->fromVersion(),
                $this->toVersion(),
            );
        } catch (\Throwable $exception) {
            return new UpcasterFixtureResult(
                fixture: $this->name(),
                eventType: $this->eventType(),
                fromVersion: $this->fromVersion(),
                toVersion: $this->toVersion(),
                status: 'failed',
                detail: $exception->getMessage(),
            );
        }

        if ($actual !== $this->expected()) {
            return new UpcasterFixtureResult(
                fixture: $this->name(),
                eventType: $this->eventType(),
                fromVersion: $this->fromVersion(),
                toVersion: $this->toVersion(),
                status: 'failed',
                detail: sprintf(
                    'Expected %s, received %s.',
                    $this->encode($this->expected()),
                    $this->encode($actual),
                ),
            );
        }

        return new UpcasterFixtureResult(
            fixture: $this->name(),
            eventType: $this->eventType(),
            fromVersion: $this->fromVersion(),
            toVersion: $this->toVersion(),
            status: 'passed',
        );
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function input(): array;

    /**
     * @return array<string, mixed>
     */
    abstract protected function expected(): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
