<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Profile\Events\ProfileCreated as DomainProfileCreated;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileListProjector;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\ProjectionListRow;

beforeEach(function (): void {
    Schema::create('projection_list_rows', function (Blueprint $table): void {
        $table->uuid('profile_id')->primary();
        $table->string('name');
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileNameCorrected::class);
});

function freshProfileId(): string
{
    return (string) Str::uuid7();
}

it('exposes the four required symbols at the flat namespace', function (): void {
    expect(class_exists(Projector::class))->toBeTrue()
        ->and(class_exists(ProjectorContext::class))->toBeTrue()
        ->and(trait_exists(\Init\Photon\VersionedState\ReadOnlyProjection::class))->toBeTrue()
        ->and(class_exists(ProjectionWriteForbiddenException::class))->toBeTrue();
});

it('lenient dispatch — silently skips events without an applyXxx handler', function (): void {
    $projector = new ProfileListProjector;
    $id = freshProfileId();

    $projector->project([
        new ProfileCreated($id, 'Ada'),
        new ProfileNameCorrected($id, 'Ada Lovelace'), // no applyProfileNameCorrected handler
    ]);

    expect(ProjectionListRow::query()->find($id)->name)->toBe('Ada');
});

it('lenient dispatch skips same-short-name handlers when the event class does not match', function (): void {
    $projector = new class extends Projector
    {
        public bool $called = false;

        public function applyProfileCreated(DomainProfileCreated $event): void
        {
            $this->called = true;
        }
    };

    $projector->project([new ProfileCreated(freshProfileId(), 'Ada')]);

    expect($projector->called)->toBeFalse();
});

it('opens an applying scope so ReadOnlyProjection writes are allowed inside project()', function (): void {
    $projector = new ProfileListProjector;
    $id = freshProfileId();

    $projector->project([new ProfileCreated($id, 'Ada')]);

    expect(ProjectionListRow::query()->find($id)->name)->toBe('Ada');
});

it('blocks save/delete/forceSave/forceDelete outside an active projector context', function (): void {
    $row = new ProjectionListRow(['profile_id' => freshProfileId(), 'name' => 'X']);

    expect(fn () => $row->save())
        ->toThrow(ProjectionWriteForbiddenException::class);
    expect(fn () => $row->forceSave())
        ->toThrow(ProjectionWriteForbiddenException::class);

    // Seed a row inside an applying scope so we can attempt deletes outside.
    $seeded = null;
    app(ProjectorContext::class)->applying(function () use (&$seeded): void {
        $seeded = ProjectionListRow::query()->create([
            'profile_id' => freshProfileId(),
            'name' => 'Seed',
        ]);
    });

    expect(fn () => $seeded->delete())
        ->toThrow(ProjectionWriteForbiddenException::class);
    expect(fn () => $seeded->forceDelete())
        ->toThrow(ProjectionWriteForbiddenException::class);
});

it('keeps ProjectorContext flags zeroed on throw inside applying() and replaying()', function (): void {
    $ctx = app(ProjectorContext::class);

    try {
        $ctx->applying(function (): void {
            throw new \RuntimeException('boom');
        });
    } catch (\RuntimeException) {
    }

    expect($ctx->isApplying())->toBeFalse()
        ->and($ctx->isReplaying())->toBeFalse();

    try {
        $ctx->replaying(function (): void {
            throw new \RuntimeException('boom');
        });
    } catch (\RuntimeException) {
    }

    expect($ctx->isApplying())->toBeFalse()
        ->and($ctx->isReplaying())->toBeFalse();
});

it('replaying() also reports isApplying() === true and stack-nests cleanly', function (): void {
    $ctx = app(ProjectorContext::class);

    $observed = $ctx->replaying(function () use ($ctx) {
        return [
            'replaying' => $ctx->isReplaying(),
            'applying' => $ctx->isApplying(),
            'inner' => $ctx->applying(fn () => [
                'replaying' => $ctx->isReplaying(),
                'applying' => $ctx->isApplying(),
            ]),
        ];
    });

    expect($observed['replaying'])->toBeTrue()
        ->and($observed['applying'])->toBeTrue()
        ->and($observed['inner']['applying'])->toBeTrue()
        ->and($observed['inner']['replaying'])->toBeTrue()
        ->and($ctx->isApplying())->toBeFalse()
        ->and($ctx->isReplaying())->toBeFalse();
});

it('EventStore::append dispatches each just-persisted event through registered projectors atomically', function (): void {
    /** @var ProjectorRegistry $registry */
    $registry = app(ProjectorRegistry::class);
    $projector = new ProfileListProjector;
    $registry->register($projector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshProfileId();

    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 1);

    expect(ProjectionListRow::query()->find($id)->name)->toBe('Ada Lovelace')
        ->and($projector->seenRenames)->toBe(['Ada Lovelace']);
});

it('rolls back BOTH the event row and projection writes when a projector throws', function (): void {
    /** @var ProjectorRegistry $registry */
    $registry = app(ProjectorRegistry::class);

    $registry->register(new class extends Projector
    {
        public function applyProfileCreated(ProfileCreated $event): void
        {
            ProjectionListRow::query()->create([
                'profile_id' => $event->profileId,
                'name' => $event->name,
            ]);

            throw new \RuntimeException('projector exploded');
        }
    });

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = freshProfileId();

    expect(fn () => $store->append(
        new ProfileCreated($id, 'Ada'),
        'profile',
        $id,
        expectedAggregateVersion: 0,
    ))->toThrow(\RuntimeException::class, 'projector exploded');

    expect(DB::table('photon_events')->where('aggregate_id', $id)->count())->toBe(0)
        ->and(ProjectionListRow::query()->where('profile_id', $id)->count())->toBe(0);
});

it('once() executes work at most once per (projector, eventId) pair across replays', function (): void {
    $counts = ['runs' => 0];

    $projector = new class($counts) extends Projector
    {
        public function __construct(private array &$counts) {}

        public function applyProfileCreated(ProfileCreated $event): void
        {
            $this->once($event, function (): void {
                $this->counts['runs']++;
            });
        }
    };

    $event = new ProfileCreated(freshProfileId(), 'Ada');

    app(ProjectorContext::class)->replaying(fn () => $projector->project([$event, $event, $event]));

    expect($counts['runs'])->toBe(1);

    // Second replay round — still at most once across the whole projector lifetime.
    app(ProjectorContext::class)->replaying(fn () => $projector->project([$event]));

    expect($counts['runs'])->toBe(1);
});
