<?php

namespace Init\Publication\Database\Seeders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;
use Init\Publication\Commands\CreatePublication;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationPayload;
use Init\Settings\Support\TranslatableLocales as SettingsTranslatableLocales;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

class DemoPublicationsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DemoPublicationsSeeder skipped in production environment.');

            return;
        }

        $localeDefinitions = SettingsTranslatableLocales::definitions()->values()->all();
        $contentFactory = new DemoPublicationLocaleContentFactory;
        $commandBus = app(CommandBus::class);

        foreach (PublicationEntityRegistry::all() as $entityCode => $entity) {
            $termIds = $this->seedTermsForEntity($entityCode, $entity);

            for ($index = 1; $index <= 10; $index++) {
                $slug = sprintf('%s-%d', $entityCode, $index);
                $publication = Publication::query()
                    ->where('entity_code', $entityCode)
                    ->where('slug', $slug)
                    ->first();

                if (! $publication) {
                    $payload = [
                        'meta' => [
                            'seeded' => true,
                            'seed_source' => static::class,
                        ],
                        'published_at' => now()->subDays(11 - $index)->toIso8601String(),
                        'locales' => [],
                    ];

                    foreach ($localeDefinitions as $localeDefinition) {
                        $locale = (string) ($localeDefinition['code'] ?? '');

                        if ($locale === '') {
                            continue;
                        }

                        $translation = $contentFactory->make(
                            $locale,
                            $entityCode,
                            $entity,
                            $index,
                        );

                        $payload['locales'][$locale] = [
                            'title' => $translation['title'],
                            'excerpt' => $translation['excerpt'],
                            'content' => $this->makeContent(
                                $translation['title'],
                                $translation['paragraphs'],
                            ),
                        ];
                    }

                    $publicationId = (string) Str::uuid7();

                    $this->dispatchAsSeeder(static function () use ($commandBus, $publicationId, $entityCode, $slug, $payload): void {
                        $commandBus->dispatch(new CreatePublication(
                            aggregateId: $publicationId,
                            entityCode: $entityCode,
                            slug: $slug,
                            payload: PublicationPayload::normalize($payload),
                            expectedAggregateVersion: 0,
                        ));
                        $commandBus->dispatch(new PublishPublication(
                            aggregateId: $publicationId,
                            expectedAggregateVersion: 1,
                        ));
                    });

                    $publication = Publication::query()->findOrFail($publicationId);
                }

                $publication->terms()->sync(
                    $this->attachableTermIds(
                        entityCode: $entityCode,
                        entity: $entity,
                        termIds: $termIds,
                        index: $index,
                    ),
                );
            }
        }
    }

    /**
     * @param  array<string, string>  $entity
     * @return array{categories: array<int, string>, tags: array<int, string>}
     */
    protected function seedTermsForEntity(string $entityCode, array $entity): array
    {
        $categoryTaxonomy = Taxonomy::query()
            ->where('code', $entity['category_taxonomy_code'])
            ->first();

        $tagTaxonomy = Taxonomy::query()
            ->where('code', $entity['tag_taxonomy_code'])
            ->first();

        if (! $categoryTaxonomy || ! $tagTaxonomy) {
            return [
                'categories' => [],
                'tags' => [],
            ];
        }

        $rootCategory = $this->upsertTerm(
            taxonomyId: (string) $categoryTaxonomy->getKey(),
            parentId: null,
            slug: $entityCode.'-featured',
            name: 'Подборка',
            description: 'Автоматически созданная корневая категория для демо-публикаций.',
            sortOrder: 10,
        );

        $categoryIds = [
            $rootCategory->getKey(),
        ];

        foreach ([
            20 => ['slug' => $entityCode.'-guides', 'name' => 'Гайды'],
            30 => ['slug' => $entityCode.'-updates', 'name' => 'Обновления'],
            40 => ['slug' => $entityCode.'-cases', 'name' => 'Кейсы'],
        ] as $sortOrder => $item) {
            $term = $this->upsertTerm(
                taxonomyId: (string) $categoryTaxonomy->getKey(),
                parentId: (string) $rootCategory->getKey(),
                slug: $item['slug'],
                name: $item['name'],
                description: 'Автоматически созданная дочерняя категория для демо-публикаций.',
                sortOrder: $sortOrder,
            );

            $categoryIds[] = $term->getKey();
        }

        $tagIds = [];

        foreach ([
            10 => ['slug' => $entityCode.'-popular', 'name' => 'Популярное'],
            20 => ['slug' => $entityCode.'-trends', 'name' => 'Тренды'],
            30 => ['slug' => $entityCode.'-expert', 'name' => 'Экспертное'],
            40 => ['slug' => $entityCode.'-digest', 'name' => 'Дайджест'],
        ] as $sortOrder => $item) {
            $term = $this->upsertTerm(
                taxonomyId: (string) $tagTaxonomy->getKey(),
                parentId: null,
                slug: $item['slug'],
                name: $item['name'],
                description: 'Автоматически созданный тег для демо-публикаций.',
                sortOrder: $sortOrder,
            );

            $tagIds[] = $term->getKey();
        }

        return [
            'categories' => $categoryIds,
            'tags' => $tagIds,
        ];
    }

    protected function upsertTerm(
        string $taxonomyId,
        ?string $parentId,
        string $slug,
        string $name,
        string $description,
        int $sortOrder,
    ): TaxonomyTerm {
        $term = TaxonomyTerm::query()->firstOrCreate(
            [
                'taxonomy_id' => $taxonomyId,
                'parent_id' => $parentId,
                'slug' => $slug,
            ],
            [
                'sort_order' => $sortOrder,
            ],
        );

        if ((int) $term->sort_order !== $sortOrder) {
            $term->sort_order = $sortOrder;
        }

        $translation = $term->translateOrNew((string) config('app.locale', 'en'));
        $translation->name = $name;
        $translation->description = $description;

        $term->save();

        return $term->fresh() ?? $term;
    }

    /**
     * @param  array<string, string>  $entity
     * @param  array{categories: array<int, string>, tags: array<int, string>}  $termIds
     * @return array<int, string>
     */
    protected function attachableTermIds(string $entityCode, array $entity, array $termIds, int $index): array
    {
        $attachIds = $this->termIdsForPublication($termIds, $index);

        if ($this->allTermsExist($attachIds)) {
            return $attachIds;
        }

        $reseededTermIds = $this->seedTermsForEntity($entityCode, $entity);
        $recoveredAttachIds = $this->termIdsForPublication($reseededTermIds, $index);

        if ($this->allTermsExist($recoveredAttachIds)) {
            return $recoveredAttachIds;
        }

        throw new \LogicException(sprintf(
            'Demo publication taxonomy terms could not be materialized for entity [%s] at item [%d].',
            $entityCode,
            $index,
        ));
    }

    /**
     * @param  array<int, string>  $termIds
     */
    protected function allTermsExist(array $termIds): bool
    {
        if ($termIds === []) {
            return true;
        }

        return TaxonomyTerm::query()
            ->whereIn('id', array_values(array_unique($termIds)))
            ->count() === count(array_unique($termIds));
    }

    /**
     * @param  array{categories: array<int, string>, tags: array<int, string>}  $termIds
     * @return array<int, string>
     */
    protected function termIdsForPublication(array $termIds, int $index): array
    {
        $categoryIds = $termIds['categories'];
        $tagIds = $termIds['tags'];

        $attachedCategoryIds = [];
        $attachedTagIds = [];

        if ($categoryIds !== []) {
            $attachedCategoryIds[] = $categoryIds[$index % count($categoryIds)];
            $attachedCategoryIds[] = $categoryIds[($index + 1) % count($categoryIds)];
        }

        if ($tagIds !== []) {
            $attachedTagIds[] = $tagIds[$index % count($tagIds)];
            $attachedTagIds[] = $tagIds[($index + 1) % count($tagIds)];
        }

        return array_values(array_unique([
            ...$attachedCategoryIds,
            ...$attachedTagIds,
        ]));
    }

    /**
     * @param  array<int, string>  $paragraphs
     * @return array<string, mixed>
     */
    protected function makeContent(string $title, array $paragraphs): array
    {
        return [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'heading',
                    'attrs' => [
                        'level' => 2,
                    ],
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => $title,
                        ],
                    ],
                ],
                ...array_map(static fn (string $paragraph): array => [
                    'type' => 'paragraph',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => $paragraph,
                        ],
                    ],
                ], $paragraphs),
            ],
        ];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    protected function dispatchAsSeeder(\Closure $work): mixed
    {
        $app = app();
        $previousAccess = $app->make(PhotonMutationAccess::class);

        $app->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                if ($documentKey === 'publications' || str_starts_with($documentKey, 'publications.')) {
                    return 'PublicationSeeder:demo-publications|Demo Publications Seeder';
                }

                throw new AuthorizationException(sprintf(
                    'You are not allowed to manage [%s].',
                    $documentKey,
                ));
            }
        });

        try {
            return $work();
        } finally {
            $app->instance(PhotonMutationAccess::class, $previousAccess);
        }
    }
}
