<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\UpcasterFixtures;

use Init\Photon\VersionedState\Releases\Events\ReleasePublished;

final class ReleasePublishedFixture extends AbstractPayloadUpcasterFixture
{
    public function name(): string
    {
        return 'release_published_v1_to_v2';
    }

    public function eventType(): string
    {
        return ReleasePublished::class;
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
            'publishedAt' => '2026-05-16T00:00:00+00:00',
        ];
    }

    protected function expected(): array
    {
        return [
            'manifest' => ['entries' => []],
            'publishedAt' => '2026-05-16T00:00:00+00:00',
        ];
    }
}
