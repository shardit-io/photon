<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\BindingKind;
use Init\Photon\VersionedState\References\Events\ReferenceCreated;
use Init\Photon\VersionedState\Serializer;

it('round-trips pinned time bindings through the serializer', function (): void {
    /** @var Serializer $serializer */
    $serializer = app(Serializer::class);

    $referenceId = (string) Str::uuid7();
    $pinnedTime = new DateTimeImmutable('2026-05-11T12:34:56Z');
    $event = new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: (string) Str::uuid7(),
        binding: new Binding(
            kind: BindingKind::PinnedTime,
            pinnedTime: $pinnedTime,
            metadata: ['note' => 'time-pin'],
        ),
        metadata: new EventMetadata(correlationId: 'corr-123'),
    );

    $envelope = $serializer->toArray($event);
    /** @var ReferenceCreated $restored */
    $restored = $serializer->fromArray($envelope, ReferenceCreated::class);

    expect($restored->referenceId)->toBe($referenceId)
        ->and($restored->binding->kind)->toBe(BindingKind::PinnedTime)
        ->and($restored->binding->pinnedTime?->format('Y-m-d H:i:s.u'))->toBe('2026-05-11 12:34:56.000000')
        ->and($restored->binding->metadata['note'])->toBe('time-pin')
        ->and($restored->metadata->correlationId)->toBe('corr-123');
});
