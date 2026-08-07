<?php

namespace Init\Publication\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Init\Publication\Models\Publication;
use Init\Publication\Models\PublicationSummary;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\TranslatableLocales;

class PublicationsController
{
    public function entities(): array
    {
        $data = [];

        foreach (PublicationEntityRegistry::all() as $code => $entity) {
            $data[] = [
                'code' => $code,
                'label' => $entity['label'],
                'singular_label' => $entity['singular_label'],
                'plural_label' => $entity['plural_label'],
            ];
        }

        return ['data' => $data];
    }

    public function index(Request $request): array
    {
        $entityCodes = array_keys(PublicationEntityRegistry::all());

        $data = $request->validate([
            'entity' => ['nullable', 'string', Rule::in($entityCodes)],
            'category' => ['nullable', 'string'],
            'tag' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
            'locale' => ['nullable', 'string', Rule::in($this->locales())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if ($locale = ($data['locale'] ?? null)) {
            App::setLocale($locale);
        }

        $query = PublicationSummary::query()
            ->with([
                'publication.translations',
                'categories.term.taxonomy',
                'tags.term.taxonomy',
            ])
            ->publiclyVisible()
            ->orderByDesc('published_at')
            ->orderByDesc('created_at');

        if ($entity = ($data['entity'] ?? null)) {
            $query->where('entity_code', $entity);
        }

        if ($search = ($data['search'] ?? null)) {
            $query->whereHas('publication', function (Builder $builder) use ($search): void {
                $this->applyTranslationSearch($builder, $search);
            });
        }

        if ($category = ($data['category'] ?? null)) {
            $query->whereHas('categories.term', function (Builder $builder) use ($category): void {
                $builder
                    ->where('taxonomy_terms.slug', $category);
            });
        }

        if ($tag = ($data['tag'] ?? null)) {
            $query->whereHas('tags.term', function (Builder $builder) use ($tag): void {
                $builder
                    ->where('taxonomy_terms.slug', $tag);
            });
        }

        $paginator = $query->paginate((int) ($data['per_page'] ?? 15));
        $items = [];

        foreach ($paginator->items() as $publication) {
            $items[] = $this->transformPublication($publication);
        }

        return [
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function show(string $entity, string $slug): array
    {
        abort_unless(PublicationEntityRegistry::hasEntity($entity), 404);

        $summary = PublicationSummary::query()
            ->with([
                'publication.translations',
                'categories.term.taxonomy',
                'tags.term.taxonomy',
            ])
            ->publiclyVisible()
            ->where('entity_code', $entity)
            ->where('slug', $slug)
            ->firstOrFail();

        return [
            'data' => $this->transformPublication($summary),
        ];
    }

    protected function transformPublication(PublicationSummary $summary): array
    {
        $publication = $summary->publication ?? $summary->publication()->withTranslation()->firstOrFail();
        $entity = PublicationEntityRegistry::entity($publication->entity_code);

        return [
            'id' => $publication->id,
            'entity' => [
                'code' => $publication->entity_code,
                'label' => $entity['label'],
            ],
            'title' => $publication->title,
            'slug' => $publication->slug,
            'excerpt' => $publication->excerpt,
            'content' => $publication->content,
            'preview_image_url' => $publication->getFirstMediaUrl('preview_image') ?: null,
            'status' => $publication->status?->value,
            'published_at' => $publication->published_at?->toIso8601String(),
            'created_at' => $publication->created_at?->toIso8601String(),
            'updated_at' => $publication->updated_at?->toIso8601String(),
            'categories' => $summary->categories
                ->filter(fn ($term): bool => $term->term !== null)
                ->values()
                ->map(fn ($term): array => [
                    'id' => $term->term->id,
                    'name' => $term->term->name,
                    'slug' => $term->term->slug,
                ])
                ->all(),
            'tags' => $summary->tags
                ->filter(fn ($term): bool => $term->term !== null)
                ->values()
                ->map(fn ($term): array => [
                    'id' => $term->term->id,
                    'name' => $term->term->name,
                    'slug' => $term->term->slug,
                ])
                ->all(),
            'meta' => $this->publicMeta($publication),
        ];
    }

    /**
     * Projection metadata is internal by default; expose keys here only when
     * the anonymous API has an explicit contract for them.
     *
     * @return array<string, mixed>
     */
    protected function publicMeta(Publication $publication): array
    {
        return [];
    }

    protected function applyTranslationSearch(Builder $query, string $search): void
    {
        $like = '%' . $search . '%';

        $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->whereTranslationLike('title', $like)
                ->orWhereTranslationLike('excerpt', $like)
                ->orWhereHas('translations', function (Builder $translationQuery) use ($like): void {
                    $translationQuery->whereRaw(
                        $this->jsonTextExpression('content', $translationQuery) . ' like ?',
                        [$like],
                    );
                });
        });
    }

    protected function jsonTextExpression(string $column, Builder $query): string
    {
        $qualifiedColumn = $query->qualifyColumn($column);

        return match ($query->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => 'CAST(' . $qualifiedColumn . ' AS CHAR)',
            default => 'CAST(' . $qualifiedColumn . ' AS TEXT)',
        };
    }

    /**
     * @return array<int, string>
     */
    protected function locales(): array
    {
        return TranslatableLocales::publicLocales();
    }
}
