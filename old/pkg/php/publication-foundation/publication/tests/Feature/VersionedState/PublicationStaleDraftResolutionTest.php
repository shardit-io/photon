<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\Filament\Releases\ThreeWayMergeUI;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\CorrectPublicationEvent;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\EditPublication;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationPayload;

it('auto-rebases disjoint stale draft changes before saving the next draft revision', function (): void {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'auto-rebase-publication',
            payload: staleResolutionPayload('Original title', 'Original excerpt'),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Original title', 'Draft excerpt'),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn (object $event): bool => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => staleResolutionPayload('Remote title', 'Original excerpt'),
            ],
            reason: 'Remote title correction',
            expectedAggregateVersion: 3,
        ));
        markPublicationDraftStale($publicationId, ['en.title']);
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Original title', 'Draft excerpt v2'),
            expectedAggregateVersion: publicationVersion($publicationId),
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $eventTypes = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->map(fn (object $event): string => $event::class)
        ->all();

    expect($eventTypes)->toContain(DraftRebased::class)
        ->and(PublicationPayload::title($publication->draft_payload))->toBe('Remote title')
        ->and(PublicationPayload::translation($publication->draft_payload, 'en')['excerpt'] ?? null)->toBe('Draft excerpt v2')
        ->and($publication->draft_stale_since)->toBeNull();
});

it('requires manual resolution for overlapping stale draft changes and persists DraftConflictResolved when chosen', function (): void {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'manual-rebase-publication',
            payload: staleResolutionPayload('Original title', 'Original excerpt'),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Local title', 'Original excerpt'),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn (object $event): bool => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => staleResolutionPayload('Remote title', 'Original excerpt'),
            ],
            reason: 'Remote title correction',
            expectedAggregateVersion: 3,
        ));
        markPublicationDraftStale($publicationId, ['en.title']);
    });

    expect(function () use ($bus, $publicationId): void {
        withPublicationMutationAccess(function () use ($bus, $publicationId): void {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: staleResolutionPayload('Another local title', 'Original excerpt'),
                expectedAggregateVersion: publicationVersion($publicationId),
            ));
        });
    })->toThrow(StaleDraftMergeRequiredException::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new ResolvePublicationDraftConflict(
            aggregateId: $publicationId,
            fieldSelections: ['en.title' => 'draft'],
            expectedAggregateVersion: publicationVersion($publicationId),
        ));
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $eventTypes = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->map(fn (object $event): string => $event::class)
        ->all();

    expect($eventTypes)->toContain(DraftConflictResolved::class)
        ->and(PublicationPayload::title($publication->draft_payload))->toBe('Local title')
        ->and($publication->draft_stale_since)->toBeNull();
});

it('treats overlapping published_at changes as a manual stale-draft merge', function (): void {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'manual-published-at-publication',
            payload: staleResolutionPayload('Original title', 'Original excerpt', publishedAt: '2026-05-14T09:00:00+00:00'),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Original title', 'Original excerpt', publishedAt: '2026-05-14T10:00:00+00:00'),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn (object $event): bool => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => staleResolutionPayload('Original title', 'Original excerpt', publishedAt: '2026-05-14T11:00:00+00:00'),
            ],
            reason: 'Remote publication date correction',
            expectedAggregateVersion: 3,
        ));
        markPublicationDraftStale($publicationId, ['published_at']);
    });

    expect(function () use ($bus, $publicationId): void {
        withPublicationMutationAccess(function () use ($bus, $publicationId): void {
            $bus->dispatch(new SavePublicationDraft(
                aggregateId: $publicationId,
                payload: staleResolutionPayload('Original title', 'Original excerpt', publishedAt: '2026-05-14T12:00:00+00:00'),
                expectedAggregateVersion: publicationVersion($publicationId),
            ));
        });
    })->toThrow(StaleDraftMergeRequiredException::class);
});

it('rejects manual stale-draft resolution when the merge surface version has changed', function (): void {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'manual-rebase-concurrency',
            payload: staleResolutionPayload('Original title', 'Original excerpt'),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Local title', 'Original excerpt'),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn (object $event): bool => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => staleResolutionPayload('Remote title', 'Original excerpt'),
            ],
            reason: 'Remote title correction',
            expectedAggregateVersion: 3,
        ));
        markPublicationDraftStale($publicationId, ['en.title']);
    });

    $expectedVersionAtOpen = publicationVersion($publicationId);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new ResolvePublicationDraftConflict(
            aggregateId: $publicationId,
            fieldSelections: ['en.title' => 'current'],
            expectedAggregateVersion: publicationVersion($publicationId),
        ));
    });

    expect(function () use ($bus, $publicationId, $expectedVersionAtOpen): void {
        withPublicationMutationAccess(function () use ($bus, $publicationId, $expectedVersionAtOpen): void {
            $bus->dispatch(new ResolvePublicationDraftConflict(
                aggregateId: $publicationId,
                fieldSelections: ['en.title' => 'draft'],
                expectedAggregateVersion: $expectedVersionAtOpen,
            ));
        });
    })->toThrow(ConcurrencyException::class);
});

it('submits manual stale-draft resolution through the edit page merge action and preserves page and action state', function (): void {
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);
    $store = app(EventStore::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'ui-manual-resolution',
            payload: staleResolutionPayload('Original title', 'Original excerpt'),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new SavePublicationDraft(
            aggregateId: $publicationId,
            payload: staleResolutionPayload('Local title', 'Original excerpt'),
            expectedAggregateVersion: 2,
        ));
    });

    $publishedEventId = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->first(fn (object $event): bool => $event instanceof PublicationPublished)
        ?->eventId;

    expect($publishedEventId)->not->toBeNull();

    withPublicationMutationAccess(function () use ($bus, $publicationId, $publishedEventId): void {
        $bus->dispatch(new CorrectPublicationEvent(
            aggregateId: $publicationId,
            correctedEventId: $publishedEventId,
            replacementPayload: [
                'payload' => staleResolutionPayload('Remote title', 'Original excerpt'),
            ],
            reason: 'Remote title correction',
            expectedAggregateVersion: 3,
        ));
        markPublicationDraftStale($publicationId, ['en.title']);
    });

    $resolution = app(StaleDraftDetector::class)->resolve(PublicationAggregate::TYPE, $publicationId);

    expect($resolution->requiresManualMerge())->toBeTrue();

    $page = new class extends EditPublication
    {
        public object $form;

        /**
         * @param  array<string, mixed>  $data
         * @param  array<int, array{name: string, data: array<string, mixed>}>  $mountedActions
         */
        public function seedForTest(Publication $record, array $data, array $mountedActions, int $expectedVersion): void
        {
            $this->record = $record;
            $this->data = $data;
            $this->mountedActions = $mountedActions;
            $this->photonEventSourcedFormState = [
                'expected_aggregate_versions' => [
                    'default' => [
                        'expected_aggregate_version' => $expectedVersion,
                    ],
                ],
            ];
            $this->form = new class
            {
                /** @var array<string, mixed> */
                public array $filled = [];

                /**
                 * @param  array<string, mixed>  $data
                 */
                public function fill(array $data): void
                {
                    $this->filled = $data;
                }
            };
        }
    };

    $page->seedForTest(
        Publication::query()->findOrFail($publicationId),
        [
            'slug' => 'pending-local-slug',
            'en' => [
                'title' => 'Pending local title',
                'excerpt' => 'Pending local excerpt',
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        [[
            'name' => 'correctPublication',
            'data' => [
                'corrected_event_id' => (string) $publishedEventId,
                'reason' => 'Keep this correction reason',
            ],
        ]],
        publicationVersion($publicationId),
    );

    app(ThreeWayMergeUI::class)->open(
        component: $page,
        record: Publication::query()->findOrFail($publicationId),
        resolution: $resolution,
        submittedData: [
            'slug' => 'pending-local-slug',
            'en' => [
                'title' => 'Pending local title',
                'excerpt' => 'Pending local excerpt',
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        submittedActionData: [
            'corrected_event_id' => (string) $publishedEventId,
            'reason' => 'Keep this correction reason',
        ],
    );

    withPublicationMutationAccess(function () use ($page): void {
        $page->submitDraftConflictAction(['en.title' => 'draft']);
    });

    $publication = Publication::query()->findOrFail($publicationId);
    $eventTypes = collect($store->loadStream(PublicationAggregate::TYPE, $publicationId))
        ->map(fn (object $event): string => $event::class)
        ->all();

    expect($eventTypes)->toContain(DraftConflictResolved::class)
        ->and(PublicationPayload::title($publication->draft_payload))->toBe('Local title')
        ->and($page->data['slug'])->toBe('pending-local-slug')
        ->and($page->data['en']['excerpt'] ?? null)->toBe('Pending local excerpt')
        ->and($page->mountedActions[0]['name'] ?? null)->toBe('correctPublication')
        ->and($page->mountedActions[0]['data']['reason'] ?? null)->toBe('Keep this correction reason')
        ->and($page->photonThreeWayMergeState)->toBe([])
        ->and($page->form->filled['slug'] ?? null)->toBe('pending-local-slug');
});

function staleResolutionPayload(string $title, string $excerpt, ?string $publishedAt = null): array
{
    return array_filter([
        'primary_locale' => 'en',
        'locales' => [
            'en' => [
                'title' => $title,
                'excerpt' => $excerpt,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        'meta' => [],
        'published_at' => $publishedAt,
    ], static fn (mixed $value): bool => $value !== null);
}

function publicationVersion(string $publicationId): int
{
    $version = app('db')->table(EventStore::TABLE)
        ->where('aggregate_type', PublicationAggregate::TYPE)
        ->where('aggregate_id', $publicationId)
        ->whereNull('release_id')
        ->orderByDesc('aggregate_version')
        ->orderByDesc('recorded_at')
        ->orderByDesc('event_id')
        ->value('aggregate_version');

    return is_numeric($version) ? max(0, (int) $version) : 0;
}

function markPublicationDraftStale(string $publicationId, array $releasedChangedPaths): void
{
    app(EventStore::class)->append(
        new DraftMarkedStale(
            aggregateId: $publicationId,
            releaseId: 'release-'.$publicationId,
            staleSince: now('UTC')->toIso8601String(),
            releasedChangedPaths: $releasedChangedPaths,
        ),
        PublicationAggregate::TYPE,
        $publicationId,
        publicationVersion($publicationId),
    );
}
