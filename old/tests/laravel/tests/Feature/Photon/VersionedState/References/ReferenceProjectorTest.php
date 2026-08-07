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

it('writes a projection row from ReferenceCreated and the repository hydrates it', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repo */
    $repo = app(ReferenceRepository::class);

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

    $ref = $repo->find($referenceId);

    expect($ref)->not->toBeNull()
        ->and($ref->sourceAggregateType)->toBe('page')
        ->and($ref->sourceAggregateId)->toBe($sourceId)
        ->and($ref->targetAggregateType)->toBe('publication')
        ->and($ref->targetAggregateId)->toBe($targetId)
        ->and($ref->binding->kind)->toBe(BindingKind::Live);
});

it('mutates target and binding when ReferenceUpdated is applied', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repo */
    $repo = app(ReferenceRepository::class);

    $referenceId = (string) Str::uuid7();
    $sourceId = (string) Str::uuid7();
    $firstTarget = (string) Str::uuid7();
    $secondTarget = (string) Str::uuid7();

    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: $sourceId,
        targetAggregateType: 'publication',
        targetAggregateId: $firstTarget,
        binding: new Binding(kind: BindingKind::Live),
    ));

    $projector->on(new ReferenceUpdated(
        referenceId: $referenceId,
        targetAggregateType: 'publication',
        targetAggregateId: $secondTarget,
        binding: new Binding(kind: BindingKind::PinnedRevision, pinnedAggregateVersion: 7),
    ));

    $ref = $repo->find($referenceId);

    expect($ref)->not->toBeNull()
        ->and($ref->targetAggregateId)->toBe($secondTarget)
        ->and($ref->binding->kind)->toBe(BindingKind::PinnedRevision)
        ->and($ref->binding->pinnedAggregateVersion)->toBe(7);
});

it('deletes the projection row on ReferenceRemoved', function (): void {
    /** @var ReferenceProjector $projector */
    $projector = app(ReferenceProjector::class);
    /** @var ReferenceRepository $repo */
    $repo = app(ReferenceRepository::class);

    $referenceId = (string) Str::uuid7();

    $projector->on(new ReferenceCreated(
        referenceId: $referenceId,
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: (string) Str::uuid7(),
        binding: new Binding(kind: BindingKind::Live),
    ));

    expect($repo->find($referenceId))->not->toBeNull();

    $projector->on(new ReferenceRemoved($referenceId));

    expect($repo->find($referenceId))->toBeNull()
        ->and(DB::table(ReferenceProjector::TABLE)->where('reference_id', $referenceId)->count())->toBe(0);
});

it('is idempotent on repeated Created events (replay convergence)', function (): void {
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
