<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Exceptions\UnregisteredCommandException;
use Tests\Feature\Photon\VersionedState\Fixtures\BoomingHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfile;
use Tests\Feature\Photon\VersionedState\Fixtures\CreateProfileHandler;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\RenameProfile;
use Tests\Feature\Photon\VersionedState\Fixtures\RenameProfileHandler;

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
});

it('resolves the handler via the container and persists the produced event', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(1);
});

it('rolls back appends when the handler throws', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, BoomingHandler::class);

    $id = (string) Str::uuid7();

    try {
        $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));
        expect(false)->toBeTrue('expected handler to throw');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('handler boom');
    }

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(0);
});

it('throws ConcurrencyException pre-flight for AggregateScopedCommand with stale expected version', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);
    $bus->register(RenameProfile::class, RenameProfileHandler::class);

    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));

    try {
        $bus->dispatch(new RenameProfile($id, 'X', expectedAggregateVersion: 0));
        expect(false)->toBeTrue('expected ConcurrencyException');
    } catch (ConcurrencyException $e) {
        expect($e->expectedVersion)->toBe(0)
            ->and($e->actualVersion)->toBe(1)
            ->and($e->aggregateType)->toBe('profile')
            ->and($e->aggregateId)->toBe($id);
    }

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(1);
});

it('passes through when AggregateScopedCommand version matches', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);
    $bus->register(RenameProfile::class, RenameProfileHandler::class);

    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));
    $bus->dispatch(new RenameProfile($id, 'Ada Lovelace', expectedAggregateVersion: 1));

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(2);
});

it('throws UnregisteredCommandException without opening a transaction', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);

    $beforeLevel = DB::transactionLevel();

    try {
        $bus->dispatch(new RenameProfile('x', 'Y'));
        expect(false)->toBeTrue('expected UnregisteredCommandException');
    } catch (UnregisteredCommandException $e) {
        expect($e->getMessage())->toContain(RenameProfile::class);
    }

    expect(DB::transactionLevel())->toBe($beforeLevel);
});
