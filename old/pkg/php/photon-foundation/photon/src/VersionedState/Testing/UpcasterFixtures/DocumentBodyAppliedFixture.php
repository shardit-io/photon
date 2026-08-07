<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\Pages\Events\DocumentBodyApplied;

final class DocumentBodyAppliedFixture extends AbstractPayloadUpcasterFixture
{
    public function name(): string
    {
        return 'document_body_applied_v1_to_v2';
    }

    public function eventType(): string
    {
        return DocumentBodyApplied::class;
    }

    public function fromVersion(): int
    {
        return 1;
    }

    public function toVersion(): int
    {
        return 2;
    }

    protected function input(): array
    {
        return [
            'snapshotUrl' => 'https://cdn.example.test/crdt-snapshots/page-7/event-9/snapshot.json',
            'sizeBytes' => 13,
            'checksum' => hash('sha256', 'body-snapshot'),
            'locale' => 'EN',
        ];
    }

    protected function expected(): array
    {
        return [
            'snapshot_url' => 'https://cdn.example.test/crdt-snapshots/page-7/event-9/snapshot.json',
            'size_bytes' => 13,
            'checksum' => hash('sha256', 'body-snapshot'),
        ];
    }
}
