<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

final readonly class UpcasterFixtureResult
{
    public function __construct(
        public string $fixture,
        public string $eventType,
        public int $fromVersion,
        public int $toVersion,
        public string $status,
        public ?string $detail = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'fixture' => $this->fixture,
            'event_type' => $this->eventType,
            'from_version' => $this->fromVersion,
            'to_version' => $this->toVersion,
            'status' => $this->status,
            'detail' => $this->detail,
        ];
    }
}
