<?php

declare(strict_types=1);

use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Exceptions\UnsupportedEventException;
use Init\Photon\VersionedState\InternalEvent;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileAggregate;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileBoom;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCrdtPatched;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileHealthChecked;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameDeeplyCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\UnknownEvent;

it('increments version on regular event and dispatches to applyXxx', function (): void {
    $agg = new ProfileAggregate;
    expect($agg->version())->toBe(0);

    $agg->apply(new ProfileCreated('p-1', 'Acme'));
    expect($agg->version())->toBe(1)
        ->and($agg->name)->toBe('Acme');
});

it('does not increment version for CorrectionEvent', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new ProfileCreated('p-1', 'Acme'));

    $agg->apply(new ProfileNameCorrected('Acme!'));

    expect($agg->version())->toBe(1)
        ->and($agg->name)->toBe('Acme!');
});

it('does not increment version for InternalEvent', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new ProfileCreated('p-1', 'Acme'));

    $agg->apply(new ProfileHealthChecked);

    expect($agg->version())->toBe(1);
});

it('does not increment version for direct DoesNotIncrementAggregateVersion (CRDT-body)', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new ProfileCreated('p-1', 'Acme'));

    $agg->apply(new ProfileCrdtPatched);

    expect($agg->version())->toBe(1);
});

it('inherits the marker through CorrectionEvent and InternalEvent', function (): void {
    expect(is_subclass_of(ProfileNameCorrected::class, DoesNotIncrementAggregateVersion::class))->toBeTrue()
        ->and(is_subclass_of(ProfileNameCorrected::class, CorrectionEvent::class))->toBeTrue()
        ->and(is_subclass_of(ProfileHealthChecked::class, DoesNotIncrementAggregateVersion::class))->toBeTrue()
        ->and(is_subclass_of(ProfileHealthChecked::class, InternalEvent::class))->toBeTrue();
});

it('throws UnsupportedEventException when no apply method exists', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new UnknownEvent);
})->throws(UnsupportedEventException::class);

it('does not advance version when applyXxx throws (rollback contract)', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new ProfileCreated('p-1', 'Acme'));
    expect($agg->version())->toBe(1);

    try {
        $agg->apply(new ProfileBoom);
        $this->fail('expected RuntimeException to bubble out');
    } catch (\RuntimeException $e) {
        expect($e->getMessage())->toBe('boom');
    }

    expect($agg->version())->toBe(1);
});

it('honors marker inheritance for a deep CorrectionEvent subclass', function (): void {
    $agg = new ProfileAggregate;
    $agg->apply(new ProfileCreated('p-1', 'Acme'));

    $agg->apply(new ProfileNameDeeplyCorrected('Deep!'));

    expect($agg->version())->toBe(1)
        ->and($agg->name)->toBe('Deep!')
        ->and(is_subclass_of(ProfileNameDeeplyCorrected::class, ProfileNameCorrected::class))->toBeTrue()
        ->and(is_subclass_of(ProfileNameDeeplyCorrected::class, CorrectionEvent::class))->toBeTrue()
        ->and(is_subclass_of(ProfileNameDeeplyCorrected::class, DoesNotIncrementAggregateVersion::class))->toBeTrue();
});
