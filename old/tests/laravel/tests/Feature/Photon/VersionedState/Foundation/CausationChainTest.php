<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

/**
 * Foundation regression coverage for the (correlation_id, command_id,
 * causation_id) triad. Verifies CausationContext scope drives metadata
 * onto persisted rows, that subsequent appends in the same command scope
 * inherit the previous event id as causation_id, and that the triad
 * survives loadStream hydration.
 */
beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
});

it('propagates correlation_id, command_id, and chained causation_id end-to-end', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var CausationContext $ctx */
    $ctx = app(CausationContext::class);

    $id = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $commandId = (string) Str::uuid7();

    $ctx->withCorrelation($correlationId, function () use ($ctx, $store, $id, $commandId): void {
        $ctx->withCommand($commandId, function () use ($store, $id): void {
            $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
            $store->append(new ProfileRenamed($id, 'Ada L.'), 'profile', $id, expectedAggregateVersion: 1);
        });
    });

    $rows = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->get();

    expect($rows)->toHaveCount(2);

    $first = json_decode((string) $rows[0]->metadata, true);
    $second = json_decode((string) $rows[1]->metadata, true);

    expect($first['correlation_id'])->toBe($correlationId)
        ->and($first['command_id'])->toBe($commandId)
        // First append in a fresh command scope has no causing event.
        ->and($first['causation_id'])->toBeNull();

    expect($second['correlation_id'])->toBe($correlationId)
        ->and($second['command_id'])->toBe($commandId)
        // Second append picks up the previous event id as its causation parent.
        ->and($second['causation_id'])->toBe((string) $rows[0]->event_id);

    /** @var list<\Init\Photon\VersionedState\Event> $loaded */
    $loaded = iterator_to_array($store->loadStream('profile', $id), false);

    expect($loaded[0]->metadata->correlationId)->toBe($correlationId)
        ->and($loaded[0]->metadata->commandId)->toBe($commandId)
        ->and($loaded[0]->metadata->causationId)->toBeNull()
        ->and($loaded[1]->metadata->correlationId)->toBe($correlationId)
        ->and($loaded[1]->metadata->commandId)->toBe($commandId)
        ->and($loaded[1]->metadata->causationId)->toBe((string) $rows[0]->event_id);
});
