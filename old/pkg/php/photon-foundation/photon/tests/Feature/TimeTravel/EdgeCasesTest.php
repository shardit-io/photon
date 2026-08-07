<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\References\Binding;
use Init\Photon\VersionedState\References\Reference;
use Init\Photon\VersionedState\References\ReferenceResolver;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\TimeTravel\AsOfQuery;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfQuery;
use Tests\Feature\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\VersionedState\References\Fixtures\PublicationDeleted;
use Tests\Feature\VersionedState\References\Fixtures\PublicationHealthChecked;
use Tests\Feature\VersionedState\References\Fixtures\PublicationRetitled;
use Tests\Feature\VersionedState\References\Fixtures\PublicationTitleCorrected;

beforeEach(function (): void {
    PublicationAggregate::$appliedEvents = 0;

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(PublicationCreated::class);
    $types->register(PublicationRetitled::class);
    $types->register(PublicationDeleted::class);
    $types->register(PublicationTitleCorrected::class);
    $types->register(PublicationHealthChecked::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('publication', PublicationAggregate::class);
});

function seedTimeTravelPublicationEvent(
    string $publicationId,
    Event $event,
    int $aggregateVersion,
    string $recordedAt,
    ?string $effectiveAt = null,
): void {
    /** @var Serializer $serializer */
    $serializer = app(Serializer::class);
    $envelope = $serializer->toArray($event);
    $nextAppendOrder = ((int) DB::table(EventStore::TABLE)->max('append_order')) + 1;

    DB::table(EventStore::TABLE)->insert([
        'event_id' => $event->eventId,
        'append_order' => $nextAppendOrder,
        'aggregate_type' => 'publication',
        'aggregate_id' => $publicationId,
        'aggregate_version' => $aggregateVersion,
        'event_type' => (string) $envelope['event_type'],
        'schema_version' => (int) $envelope['schema_version'],
        'payload' => json_encode($envelope['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'metadata' => json_encode($envelope['metadata'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => $effectiveAt ?? $recordedAt,
        'recorded_at' => $recordedAt,
        'bumps_aggregate_version' => ! $event instanceof DoesNotIncrementAggregateVersion,
    ]);
}

function timeTravelReference(string $publicationId, DateTimeImmutable $timestamp): Reference
{
    return new Reference(
        referenceId: (string) Str::uuid7(),
        sourceAggregateType: 'page',
        sourceAggregateId: (string) Str::uuid7(),
        targetAggregateType: 'publication',
        targetAggregateId: $publicationId,
        binding: Binding::pinnedTime($timestamp),
    );
}

it('returns null when the aggregate was not yet created at the cutoff', function (): void {
    $publicationId = (string) Str::uuid7();
    seedTimeTravelPublicationEvent($publicationId, new PublicationCreated($publicationId, 'later'), 1, '2026-05-11 10:00:00.000000');

    $aggregate = app(AsOfQuery::class)->find(
        'publication',
        $publicationId,
        new \DateTimeImmutable('2026-05-11 09:59:59.000000', new \DateTimeZone('UTC')),
    );

    expect($aggregate)->toBeNull();
});

it('returns deleted aggregate truth when the stream was deleted before the cutoff', function (): void {
    $publicationId = (string) Str::uuid7();
    seedTimeTravelPublicationEvent($publicationId, new PublicationCreated($publicationId, 'title'), 1, '2026-05-11 10:00:00.000000');
    seedTimeTravelPublicationEvent($publicationId, new PublicationDeleted, 2, '2026-05-11 10:05:00.000000');

    /** @var PublicationAggregate $aggregate */
    $aggregate = app(AsOfQuery::class)->find(
        'publication',
        $publicationId,
        new \DateTimeImmutable('2026-05-11 10:06:00.000000', new \DateTimeZone('UTC')),
    );

    expect($aggregate)->toBeInstanceOf(PublicationAggregate::class)
        ->and($aggregate->deleted)->toBeTrue()
        ->and($aggregate->version())->toBe(2);
});

it('excludes future-effective events from direct and reference-based pinned-time reads', function (): void {
    $publicationId = (string) Str::uuid7();
    seedTimeTravelPublicationEvent($publicationId, new PublicationCreated($publicationId, 'draft'), 1, '2026-05-11 10:00:00.000000');
    seedTimeTravelPublicationEvent(
        $publicationId,
        new PublicationRetitled('future title'),
        2,
        '2026-05-11 10:30:00.000000',
        '2026-05-11 12:00:00.000000',
    );
    $cutoff = new \DateTimeImmutable('2026-05-11 11:00:00.000000', new \DateTimeZone('UTC'));

    /** @var PublicationAggregate $direct */
    $direct = app(AsOfQuery::class)->find('publication', $publicationId, $cutoff);
    /** @var PublicationAggregate $resolved */
    $resolved = app(ReferenceResolver::class)->resolve(timeTravelReference($publicationId, $cutoff));

    expect($direct)->toBeInstanceOf(PublicationAggregate::class)
        ->and($direct->title)->toBe('draft')
        ->and($direct->version())->toBe(1);
    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('draft')
        ->and($resolved->version())->toBe(1);
});

it('shows corrected truth once the correction is effective at or before the cutoff', function (): void {
    $publicationId = (string) Str::uuid7();
    seedTimeTravelPublicationEvent($publicationId, new PublicationCreated($publicationId, 'v1'), 1, '2026-05-11 10:00:00.000000');
    seedTimeTravelPublicationEvent($publicationId, new PublicationRetitled('wrong'), 2, '2026-05-11 10:01:00.000000');
    seedTimeTravelPublicationEvent($publicationId, new PublicationTitleCorrected('correct'), 2, '2026-05-11 10:02:00.000000');

    /** @var PublicationAggregate $aggregate */
    $aggregate = app(AsOfQuery::class)->find(
        'publication',
        $publicationId,
        new \DateTimeImmutable('2026-05-11 10:02:30.000000', new \DateTimeZone('UTC')),
    );

    expect($aggregate)->toBeInstanceOf(PublicationAggregate::class)
        ->and($aggregate->title)->toBe('correct')
        ->and($aggregate->version())->toBe(2);
});

it('discovers bulk historical aggregates by cutoff and returns keyed results', function (): void {
    $marchPublicationId = (string) Str::uuid7();
    $deletedPublicationId = (string) Str::uuid7();
    $futurePublicationId = (string) Str::uuid7();
    $cutoff = new \DateTimeImmutable('2026-03-31 23:59:59.000000', new \DateTimeZone('UTC'));

    seedTimeTravelPublicationEvent($marchPublicationId, new PublicationCreated($marchPublicationId, 'march'), 1, '2026-03-01 10:00:00.000000');
    seedTimeTravelPublicationEvent($deletedPublicationId, new PublicationCreated($deletedPublicationId, 'deleted'), 1, '2026-03-02 10:00:00.000000');
    seedTimeTravelPublicationEvent($deletedPublicationId, new PublicationDeleted, 2, '2026-03-15 10:00:00.000000');
    seedTimeTravelPublicationEvent($futurePublicationId, new PublicationCreated($futurePublicationId, 'april'), 1, '2026-04-01 00:00:00.000000');

    $catalog = app(BulkAsOfQuery::class)->findMany('publication', $cutoff);

    $resolvedIds = array_keys(iterator_to_array($catalog));
    sort($resolvedIds);
    $expectedIds = [$deletedPublicationId, $marchPublicationId];
    sort($expectedIds);

    expect($resolvedIds)->toBe($expectedIds);
});
