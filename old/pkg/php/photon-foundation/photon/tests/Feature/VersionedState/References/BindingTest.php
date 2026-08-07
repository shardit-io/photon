<?php

declare(strict_types=1);

use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\BindingKind;

it('accepts a live binding with no pinning data', function (): void {
    $binding = new Binding(kind: BindingKind::Live);

    expect($binding->kind)->toBe(BindingKind::Live)
        ->and($binding->pinnedAggregateVersion)->toBeNull()
        ->and($binding->pinnedTime)->toBeNull()
        ->and($binding->metadata)->toBe([]);
});

it('offers factory helpers for the supported binding kinds', function (): void {
    $time = new DateTimeImmutable('2026-05-10T11:22:33Z');

    expect(Binding::live()->kind)->toBe(BindingKind::Live)
        ->and(Binding::pinnedRevision(7)->pinnedAggregateVersion)->toBe(7)
        ->and(Binding::pinnedTime($time)->pinnedTime?->format('Y-m-d H:i:s.u'))->toBe('2026-05-10 11:22:33.000000')
        ->and(Binding::sample('hero-banner')->metadata['sample_id'])->toBe('hero-banner');
});

it('requires pinned_aggregate_version for pinned revision', function (): void {
    new Binding(kind: BindingKind::PinnedRevision);
})->throws(InvalidArgumentException::class);

it('rejects pinned_time on a pinned revision binding', function (): void {
    new Binding(
        kind: BindingKind::PinnedRevision,
        pinnedAggregateVersion: 3,
        pinnedTime: new DateTimeImmutable('2026-05-01T00:00:00Z'),
    );
})->throws(InvalidArgumentException::class);

it('requires pinned_time for pinned time', function (): void {
    new Binding(kind: BindingKind::PinnedTime);
})->throws(InvalidArgumentException::class);

it('requires sample_id metadata for sample', function (): void {
    new Binding(kind: BindingKind::Sample);
})->throws(InvalidArgumentException::class);

it('rejects pinned_aggregate_version on a sample binding', function (): void {
    new Binding(
        kind: BindingKind::Sample,
        pinnedAggregateVersion: 3,
        metadata: ['sample_id' => 'hero-banner'],
    );
})->throws(InvalidArgumentException::class);

it('rejects pinned_time on a sample binding', function (): void {
    new Binding(
        kind: BindingKind::Sample,
        pinnedTime: new DateTimeImmutable('2026-05-01T00:00:00Z'),
        metadata: ['sample_id' => 'hero-banner'],
    );
})->throws(InvalidArgumentException::class);

it('requires sample_id to be a non-empty string for sample', function (mixed $sampleId): void {
    expect(fn () => new Binding(
        kind: BindingKind::Sample,
        metadata: ['sample_id' => $sampleId],
    ))->toThrow(InvalidArgumentException::class);
})->with([
    [0],
    [false],
    [[]],
    [new stdClass],
    ['   '],
]);

it('round-trips through toArray and fromArray', function (): void {
    $time = new DateTimeImmutable('2026-05-10T11:22:33Z');
    $binding = new Binding(
        kind: BindingKind::PinnedTime,
        pinnedTime: $time,
        metadata: ['note' => 'staging-pin'],
    );

    $restored = Binding::fromArray($binding->toArray());

    expect($restored->kind)->toBe(BindingKind::PinnedTime)
        ->and($restored->pinnedTime?->getTimestamp())->toBe($time->getTimestamp())
        ->and($restored->metadata['note'])->toBe('staging-pin');
});
