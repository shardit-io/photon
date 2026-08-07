<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\BindingKind;
use Init\Photon\VersionedState\References\Events\ReferenceCreated;
use Init\Photon\VersionedState\References\Events\ReferenceRemoved;
use Init\Photon\VersionedState\References\Events\ReferenceUpdated;
use Init\Photon\VersionedState\References\ReferenceProjector;
use Init\Photon\VersionedState\References\ReferenceRepository;

it('writes a projection row from reference created and the repository hydrates it', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repository */
    $repository = app(ReferenceRepository::class);

    $referenceId = (string) Str::uuid7();
    $sourceId = (string) Str::uuid7();
    $targetId = (string) Str::uuid7();

    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: $sourceId,
        targetAggregateType: 'publication',
        targetAggregateId: $targetId,
        binding: new Binding(kind: BindingKind::Live),
    ));

    $reference = $repository->find($referenceId);

    expect($reference)->not->toBeNull()
        ->and($reference->sourceAggregateType)->toBe('page')
        ->and($reference->sourceAggregateId)->toBe($sourceId)
        ->and($reference->targetAggregateType)->toBe('publication')
        ->and($reference->targetAggregateId)->toBe($targetId)
        ->and($reference->binding->kind)->toBe(BindingKind::Live);
});

it('mutates target and binding when reference updated is applied', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repository */
    $repository = app(ReferenceRepository::class);

    $referenceId = (string) Str::uuid7();
    $sourceId = (string) Str::uuid7();
    $firstTargetId = (string) Str::uuid7();
    $secondTargetId = (string) Str::uuid7();

    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: $sourceId,
        targetAggregateType: 'publication',
        targetAggregateId: $firstTargetId,
        binding: new Binding(kind: BindingKind::Live),
    ));

    $projector->on(new ReferenceUpdated(
        referenceId: $referenceId,
        targetAggregateType: 'publication',
        targetAggregateId: $secondTargetId,
        binding: new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 7),
    ));

    $reference = $repository->find($referenceId);

    expect($reference)->not->toBeNull()
        ->and($reference->sourceAggregateId)->toBe($sourceId)
        ->and($reference->targetAggregateId)->toBe($secondTargetId)
        ->and($reference->binding->kind)->toBe(BindingKind::PinnedRevision)
        ->and($reference->binding->pinnedAggregateVersion)->toBe(7);
});

it('deletes the projection row on reference removed', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repository */
    $repository = app(ReferenceRepository::class);

    $referenceId = (string) Str::uuid7();

    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: (string) Str::uuid7(),
        binding: new Binding(kind: BindingKind::Live),
    ));

    expect($repository->find($referenceId))->not->toBeNull();

    $projector->on(new ReferenceRemoved($referenceId));

    expect($repository->find($referenceId))->toBeNull()
        ->and(DB::table(ReferenceProjector::TABLE)->where('reference_id', $referenceId)->count())->toBe(0);
});

it('is idempotent on repeated created events', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);

    $referenceId = (string) Str::uuid7();
    $event = new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: (string) Str::uuid7(),
        binding: new Binding(kind: BindingKind::Live),
    );

    $projector->on($event);
    $projector->on($event);

    expect(DB::table(ReferenceProjector::TABLE)->where('reference_id', $referenceId)->count())->toBe(1);
});
