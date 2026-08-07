<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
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

function decodeMetadataFor(string $aggregateId): array
{
    $row = DB::table('photon_events')
        ->where('aggregate_id', $aggregateId)
        ->orderBy('aggregate_version')
        ->first();

    expect($row)->not->toBeNull();

    return json_decode((string) $row->metadata, true);
}

it('auto-generates command_id and correlation_id when no scope is active', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $id = (string) Str::uuid7();
    $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));

    $metadata = decodeMetadataFor($id);

    expect($metadata['command_id'])->not->toBeEmpty()
        ->and($metadata['correlation_id'])->not->toBeEmpty()
        // First event in a command scope has no causing event.
        ->and($metadata['causation_id'])->toBeNull();
});

it('inherits the active correlation_id from CausationContext over a fresh one', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    /** @var CausationContext $ctx */
    $ctx = app(CausationContext::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $id = (string) Str::uuid7();

    $ctx->withCorrelation('11111111-2222-7333-8444-555555555555', function () use ($bus, $id): void {
        $bus->dispatch(new CreateProfile($id, 'Ada', expectedAggregateVersion: 0));
    });

    expect(decodeMetadataFor($id)['correlation_id'])->toBe('11111111-2222-7333-8444-555555555555');
});

it('chains causation_id across appends inside a single command handler', function (): void {
    // CreateProfileHandler appends only one event, so to assert chaining we
    // need a handler that appends two — register a custom one inline by
    // making CreateProfileHandler emit a follow-up via a stub. Use the
    // existing RenameProfileHandler with version=1 in a sibling step to
    // produce two events in the SAME command via withCommand.
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var CausationContext $ctx */
    $ctx = app(CausationContext::class);

    $id = (string) Str::uuid7();

    // Manually open a command scope and append two events directly through
    // the EventStore: the second must carry causation_id == first.eventId.
    $ctx->withCorrelation((string) Str::uuid7(), function () use ($store, $ctx, $id): void {
        $ctx->withCommand((string) Str::uuid7(), function () use ($store, $id): void {
            $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
            $store->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 1);
        });
    });

    $rows = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->get()
        ->all();

    $first = json_decode((string) $rows[0]->metadata, true);
    $second = json_decode((string) $rows[1]->metadata, true);

    expect($first['causation_id'])->toBeNull()
        ->and($second['causation_id'])->toBe((string) $rows[0]->event_id)
        ->and($second['command_id'])->toBe($first['command_id'])
        ->and($second['correlation_id'])->toBe($first['correlation_id']);
});

it('does not overwrite caller-provided non-null triad fields', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    /** @var EventStore $store */
    $store = app(EventStore::class);

    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $id = (string) Str::uuid7();
    $forcedCorrelation = '99999999-aaaa-7bbb-8ccc-dddddddddddd';

    // Append directly with forged correlation; the rest is null and should
    // be auto-filled by EventStore.
    $store->append(
        (new ProfileCreated($id, 'Ada'))->withMetadata(new EventMetadata(correlationId: $forcedCorrelation)),
        'profile',
        $id,
        expectedAggregateVersion: 0,
    );

    $metadata = decodeMetadataFor($id);

    expect($metadata['correlation_id'])->toBe($forcedCorrelation)
        // command_id/causation_id remain null because no command scope was active
        ->and($metadata['command_id'])->toBeNull();
});

it('CommandBus rolls back the command_id scope on handler exception (correlation does not leak)', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    /** @var CausationContext $ctx */
    $ctx = app(CausationContext::class);

    $bus->register(CreateProfile::class, \Tests\Feature\Photon\VersionedState\Fixtures\BoomingHandler::class);

    try {
        $bus->dispatch(new CreateProfile((string) Str::uuid7(), 'X', expectedAggregateVersion: 0));
    } catch (RuntimeException) {
        // expected
    }

    expect($ctx->currentCommandId())->toBeNull()
        ->and($ctx->currentCorrelationId())->toBeNull();
});

it('opens a fresh correlation scope per dispatch when none is active', function (): void {
    /** @var CommandBus $bus */
    $bus = app(CommandBus::class);
    $bus->register(CreateProfile::class, CreateProfileHandler::class);

    $idA = (string) Str::uuid7();
    $idB = (string) Str::uuid7();

    $bus->dispatch(new CreateProfile($idA, 'A', expectedAggregateVersion: 0));
    $bus->dispatch(new CreateProfile($idB, 'B', expectedAggregateVersion: 0));

    expect(decodeMetadataFor($idA)['correlation_id'])->not->toBe(decodeMetadataFor($idB)['correlation_id']);
});
