<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ReplayContext;
use Init\Publication\Actions\SyncPublicationTaxonomiesAction;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Aggregates\PublicationTermMembership;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\ReplacePublicationTermMembership;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationTermMembershipReplaced;
use Init\Publication\Models\PublicationSummary;
use Init\Publication\Models\PublicationSummaryTerm;
use Init\Publication\Projectors\PublicationSummaryProjector;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationPayload;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

beforeEach(function (): void {
    LocaleSetting::query()->delete();

    LocaleSetting::query()->create([
        'code' => 'en',
        'label' => 'English',
        'status' => LocaleStatus::ACTIVE,
        'is_default' => true,
        'sort_order' => 0,
    ]);

    app(SyncPublicationTaxonomiesAction::class)->handle();
});

it('projects membership snapshots into publication summaries through the command bus', function (): void {
    $category = createSummaryTerm('blog', 'category', 'news', 'News');
    $tag = createSummaryTerm('blog', 'tag', 'featured', 'Featured');
    $publicationId = (string) Str::uuid7();
    $bus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($bus, $publicationId, $category, $tag): void {
        $bus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: 'blog',
            slug: 'summary-projection',
            payload: PublicationPayload::normalize([
                'locales' => [
                    'en' => [
                        'title' => 'Summary projection',
                        'excerpt' => null,
                        'content' => ['type' => 'doc', 'content' => []],
                    ],
                ],
            ]),
            expectedAggregateVersion: 0,
        ));
        $bus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $bus->dispatch(new ReplacePublicationTermMembership(
            publicationId: $publicationId,
            entityCode: 'blog',
            categoryTermIds: [$category->id],
            tagTermIds: [$tag->id],
            expectedAggregateVersion: 0,
        ));
    });

    $summary = PublicationSummary::query()
        ->with(['publication.translations', 'categories.term', 'tags.term'])
        ->findOrFail($publicationId);

    expect($summary->slug)->toBe('summary-projection')
        ->and($summary->status)->toBe('published')
        ->and($summary->membership_aggregate_version)->toBe(1)
        ->and($summary->publication?->title)->toBe('Summary projection')
        ->and($summary->categories->pluck('term.slug')->all())->toBe(['news'])
        ->and($summary->tags->pluck('term.slug')->all())->toBe(['featured']);
});

it('converges when membership history is replayed before publication lifecycle history', function (): void {
    $category = createSummaryTerm('blog', 'category', 'events', 'Events');
    $tag = createSummaryTerm('blog', 'tag', 'launch', 'Launch');
    $publicationId = (string) Str::uuid7();
    $events = [
        new PublicationTermMembershipReplaced(
            publicationId: $publicationId,
            entityCode: 'blog',
            categoryTermIds: [$category->id],
            tagTermIds: [$tag->id],
        ),
        new PublicationCreated(
            publicationId: $publicationId,
            entityCode: 'blog',
            slug: 'order-independent',
            payload: PublicationPayload::normalize([
                'published_at' => now()->toIso8601String(),
                'locales' => [
                    'en' => [
                        'title' => 'Order independent',
                        'excerpt' => null,
                        'content' => ['type' => 'doc', 'content' => []],
                    ],
                ],
            ]),
        ),
        new PublicationPublished(
            publicationId: $publicationId,
            payload: PublicationPayload::normalize([
                'published_at' => now()->toIso8601String(),
                'locales' => [
                    'en' => [
                        'title' => 'Order independent',
                        'excerpt' => null,
                        'content' => ['type' => 'doc', 'content' => []],
                    ],
                ],
            ]),
        ),
    ];

    appendSummaryEvent($events[0], PublicationTermMembership::TYPE, $publicationId, 0);
    appendSummaryEvent($events[1], PublicationAggregate::TYPE, $publicationId, 0);
    appendSummaryEvent($events[2], PublicationAggregate::TYPE, $publicationId, 1);

    $baseline = captureSummaryState($publicationId);

    PublicationSummaryTerm::query()->where('publication_id', $publicationId)->delete();
    PublicationSummary::query()->where('publication_id', $publicationId)->delete();

    app(ReplayContext::class)->replaying(function () use ($events): void {
        app(PublicationSummaryProjector::class)->project($events);
    });

    expect(captureSummaryState($publicationId))->toBe($baseline);
});

function createSummaryTerm(string $entityCode, string $kind, string $slug, string $name): TaxonomyTerm
{
    $taxonomyCode = $kind === 'category'
        ? PublicationEntityRegistry::entity($entityCode)['category_taxonomy_code']
        : PublicationEntityRegistry::entity($entityCode)['tag_taxonomy_code'];

    $taxonomy = Taxonomy::query()->where('code', $taxonomyCode)->firstOrFail();
    $term = TaxonomyTerm::query()->create([
        'taxonomy_id' => $taxonomy->id,
        'parent_id' => null,
        'slug' => $slug,
        'sort_order' => 0,
    ]);

    DB::table('taxonomy_term_translations')->insert([
        'taxonomy_term_id' => $term->id,
        'locale' => 'en',
        'name' => $name,
        'description' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $term->fresh();
}

function appendSummaryEvent(object $event, string $aggregateType, string $aggregateId, ?int $expectedAggregateVersion): void
{
    app(EventStore::class)->append(
        $event,
        $aggregateType,
        $aggregateId,
        $expectedAggregateVersion,
        new AppendContext,
    );
}

function captureSummaryState(string $publicationId): array
{
    $summary = PublicationSummary::query()
        ->with(['publication.translations', 'categories.term', 'tags.term'])
        ->findOrFail($publicationId);

    return [
        'slug' => $summary->slug,
        'status' => $summary->status,
        'membership_aggregate_version' => $summary->membership_aggregate_version,
        'title' => $summary->publication?->title,
        'categories' => $summary->categories->pluck('term.slug')->all(),
        'tags' => $summary->tags->pluck('term.slug')->all(),
    ];
}
