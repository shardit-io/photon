<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\ReleasePublishManifest;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;
use Init\Photon\VersionedState\Releases\ReleasePublishedV1ToV2Upcaster;

it('serializes and hydrates manifest-carrying release published events', function (): void {
    $serializer = app(Serializer::class);
    $event = new ReleasePublished(new ReleasePublishManifest([
        new ReleasePublishManifestEntry(
            aggregateType: 'publication',
            aggregateId: 'publication-1',
            releaseVersion: 2,
            liveVersionBefore: 3,
            liveVersionAfter: 4,
            summary: ['title' => 'Manifest title'],
        ),
    ]));

    $hydrated = $serializer->fromArray($serializer->toArray($event), ReleasePublished::class);

    expect($hydrated)->toBeInstanceOf(ReleasePublished::class)
        ->and($hydrated->manifest->entries()[0]->summary['title'] ?? null)->toBe('Manifest title');
});

it('upcasts legacy release published payloads into the manifest shape', function (): void {
    $payload = (new ReleasePublishedV1ToV2Upcaster)->upcast([
        'publishedAt' => '2026-05-14 10:00:00.000000',
    ], 1);

    expect($payload['manifest']['entries'] ?? null)->toBe([])
        ->and($payload['publishedAt'] ?? null)->toBe('2026-05-14 10:00:00.000000');
});
