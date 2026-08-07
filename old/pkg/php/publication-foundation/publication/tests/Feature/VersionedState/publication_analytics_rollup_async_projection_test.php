<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Async\ReadYourWritesGuard;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Models\PublicationAnalyticsRollup;
use Init\Publication\Projectors\PublicationAnalyticsRollupProjector;

it('projects publication analytics rollups through the async outbox queue job', function (): void {
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => true,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $publicationId = (string) Str::uuid7();
    $event = new PublicationCreated(
        publicationId: $publicationId,
        entityCode: 'blog',
        slug: 'rollup-draft-publication',
        payload: [
            'primary_locale' => 'en',
            'locales' => [
                'en' => [
                    'title' => 'Rollup draft publication',
                    'excerpt' => 'Analytics projection',
                    'content' => null,
                ],
            ],
        ],
    );

    $store->append($event, PublicationAggregate::TYPE, $publicationId, 0);

    $rollup = PublicationAnalyticsRollup::query()->find('global');

    expect($rollup)->not->toBeNull()
        ->and($rollup?->last_event_id)->toBe($event->eventId)
        ->and((int) ($rollup?->draft_count ?? 0))->toBe(1)
        ->and((int) ($rollup?->published_count ?? 0))->toBe(0)
        ->and(DB::table('event_outbox')->where('projector', PublicationAnalyticsRollupProjector::class)->whereNotNull('processed_at')->count())->toBe(1);
});

it('catches up publication analytics rollups beyond the per-batch drain limit', function (): void {
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => false,
        'photon.versioned_state.async.drain_job_limit' => 25,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $lastEventId = null;

    for ($index = 1; $index <= 120; $index++) {
        $publicationId = (string) Str::uuid7();
        $event = new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'rollup-backlog-'.$index,
            payload: [
                'primary_locale' => 'en',
                'locales' => [
                    'en' => [
                        'title' => 'Rollup backlog '.$index,
                        'excerpt' => 'Queued analytics row '.$index,
                        'content' => null,
                    ],
                ],
            ],
        );

        $store->append($event, PublicationAggregate::TYPE, $publicationId, 0);
        $lastEventId = $event->eventId;
    }

    expect(PublicationAnalyticsRollup::query()->find('global'))->toBeNull();

    /** @var ReadYourWritesGuard $guard */
    $guard = app(ReadYourWritesGuard::class);
    $rollup = $guard->read(
        surface: 'publication.analytics.rollup',
        subject: ['scope' => 'global'],
        lastRecordedEventId: $lastEventId,
        read: fn (): PublicationAnalyticsRollup => PublicationAnalyticsRollup::query()->findOrFail('global'),
    );

    expect($rollup)->toBeInstanceOf(PublicationAnalyticsRollup::class)
        ->and($rollup->last_event_id)->toBe($lastEventId)
        ->and($rollup->draft_count)->toBe(120)
        ->and(DB::table('event_outbox')->where('projector', PublicationAnalyticsRollupProjector::class)->whereNotNull('processed_at')->count())->toBe(120);
});
