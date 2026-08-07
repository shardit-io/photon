<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CommandBus;
use Init\Publication\Actions\SyncPublicationTaxonomiesAction;
use Init\Publication\Commands\ReplacePublicationTermMembership;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationPayload;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;
beforeEach(function () {
    LocaleSetting::query()->delete();

    LocaleSetting::query()->create([
        'code' => 'ru',
        'label' => 'Russian',
        'status' => LocaleStatus::ACTIVE,
        'is_default' => true,
        'sort_order' => 0,
    ]);
    LocaleSetting::query()->create([
        'code' => 'en',
        'label' => 'English',
        'status' => LocaleStatus::ACTIVE,
        'is_default' => false,
        'sort_order' => 1,
    ]);

    app(SyncPublicationTaxonomiesAction::class)->handle();
});

it('returns translated publication payloads for the requested locale', function () {
    createPublishedPublication([
        'entity_code' => 'blog',
        'slug' => 'hello-world',
        'meta' => [
            'internal_notes' => 'hidden',
            'feature_flag' => true,
        ],
        'locales' => [
            'ru' => [
                'title' => 'Привет, мир',
                'excerpt' => 'Русский анонс',
                'content' => ['type' => 'doc', 'content' => []],
            ],
            'en' => [
                'title' => 'Hello, world',
                'excerpt' => 'English excerpt',
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
    ]);

    $response = $this->getJson('/api/publications/v1/publications?locale=en');

    $response->assertOk()
        ->assertJsonPath('data.0.title', 'Hello, world')
        ->assertJsonPath('data.0.excerpt', 'English excerpt')
        ->assertJsonPath('data.0.slug', 'hello-world')
        ->assertJsonPath('data.0.meta', []);
});

it('searches publications by translated title', function () {
    createPublishedPublication([
        'entity_code' => 'blog',
        'slug' => 'city-launch',
        'locales' => [
            'ru' => [
                'title' => 'Запуск города',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
            'en' => [
                'title' => 'City launch',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
    ]);

    $response = $this->getJson('/api/publications/v1/publications?locale=en&search=City');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'City launch');
});

it('filters publications through summary categories and tags', function () {
    $category = createPublicationTerm('blog', 'category', 'announcements', 'Announcements');
    $tag = createPublicationTerm('blog', 'tag', 'featured', 'Featured');

    createPublishedPublication([
        'entity_code' => 'blog',
        'slug' => 'with-membership',
        'locales' => [
            'en' => [
                'title' => 'With membership',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
        'category_term_ids' => [$category->id],
        'tag_term_ids' => [$tag->id],
    ]);

    createPublishedPublication([
        'entity_code' => 'blog',
        'slug' => 'without-membership',
        'locales' => [
            'en' => [
                'title' => 'Without membership',
                'excerpt' => null,
                'content' => ['type' => 'doc', 'content' => []],
            ],
        ],
    ]);

    $response = $this->getJson('/api/publications/v1/publications?locale=en&category=announcements&tag=featured');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'with-membership')
        ->assertJsonPath('data.0.categories.0.slug', 'announcements')
        ->assertJsonPath('data.0.tags.0.slug', 'featured');
});

it('rejects draft locales in the public api', function () {
    LocaleSetting::query()->where('code', 'en')->firstOrFail()->update([
        'status' => LocaleStatus::DRAFT,
    ]);

    $response = $this->getJson('/api/publications/v1/publications?locale=en');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['locale']);
});

/**
 * @param array{
 *     entity_code: string,
 *     slug: string,
 *     meta?: array<string, mixed>,
 *     locales: array<string, array{title: string, excerpt: ?string, content: mixed}>,
 *     category_term_ids?: list<string>,
 *     tag_term_ids?: list<string>
 * } $attributes
 */
function createPublishedPublication(array $attributes): Publication
{
    $publicationId = (string) Str::uuid7();
    $commandBus = app(CommandBus::class);

    withPublicationMutationAccess(function () use ($attributes, $commandBus, $publicationId): void {
        $commandBus->dispatch(new CreatePublication(
            aggregateId: $publicationId,
            entityCode: $attributes['entity_code'],
            slug: $attributes['slug'],
            payload: PublicationPayload::normalize([
                'meta' => $attributes['meta'] ?? [],
                'published_at' => now()->toIso8601String(),
                'locales' => $attributes['locales'],
            ]),
            expectedAggregateVersion: 0,
        ));
        $commandBus->dispatch(new PublishPublication(
            aggregateId: $publicationId,
            expectedAggregateVersion: 1,
        ));
        $commandBus->dispatch(new ReplacePublicationTermMembership(
            publicationId: $publicationId,
            entityCode: $attributes['entity_code'],
            categoryTermIds: $attributes['category_term_ids'] ?? [],
            tagTermIds: $attributes['tag_term_ids'] ?? [],
            expectedAggregateVersion: 0,
        ));
    });

    return Publication::query()->findOrFail($publicationId);
}

function createPublicationTerm(string $entityCode, string $kind, string $slug, string $name): TaxonomyTerm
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
