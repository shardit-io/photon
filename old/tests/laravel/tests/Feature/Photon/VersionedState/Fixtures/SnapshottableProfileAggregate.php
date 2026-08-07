<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\SnapshotCapable;

final class SnapshottableProfileAggregate extends Aggregate implements SnapshotCapable
{
    public string $name = '';

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileRenamed(ProfileRenamed $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileNameCorrected(ProfileNameCorrected $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileNameDeeplyCorrected(ProfileNameDeeplyCorrected $event): void
    {
        $this->name = $event->name;
    }

    public function toSnapshotPayload(): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version,
        ];
    }

    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        $instance = new static;
        $instance->name = (string) ($payload['name'] ?? '');
        $instance->version = (int) ($payload['version'] ?? 0);

        return $instance;
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }
}
