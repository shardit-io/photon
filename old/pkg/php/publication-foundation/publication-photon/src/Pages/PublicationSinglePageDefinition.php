<?php

namespace Init\PublicationPhoton\Pages;

use Illuminate\Database\Eloquent\Builder;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Publication\Models\Publication;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadConsumer;
use Init\Photon\Pages\Contracts\PhotonSearchablePageDefinition;
use Init\Photon\Search\Support\PhotonSearchPageCandidate;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceStore;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PublicationSinglePageDefinition extends AbstractPublicationPhotonPageDefinition implements PhotonSearchablePageDefinition
{
    public function __construct(
        string $entityCode,
        PhotonWorkspaceContext $workspaceContext,
        PhotonWorkspaceStore $workspaceStore,
        protected TemporaryUploadConsumer $temporaryUploadConsumer,
    ) {
        parent::__construct($entityCode, $workspaceContext, $workspaceStore);
    }

    public function key(): string
    {
        return 'publication:' . $this->entityCode . ':single';
    }

    public function name(): string
    {
        return $this->entityLabel() . ' ' . $this->copy('Article Template', 'Шаблон статьи');
    }

    public function description(): ?string
    {
        return $this->copy(
            'Builder changes apply to every record of this entity, while inline article edits write back to the current publication.',
            'Изменения builder применяются ко всем записям этой сущности, а inline-правки статьи сохраняются в текущую публикацию.',
        );
    }

    public function kind(): string
    {
        return 'template';
    }

    public function routePattern(): string
    {
        return $this->singleRoute();
    }

    public function navigationRoute(): ?string
    {
        $publication = $this->latestPublishedPublication();

        if (! $publication instanceof Publication) {
            return null;
        }

        return $this->buildRoute($this->singleRoute(), [
            'slug' => $publication->slug,
        ]);
    }

    public function canOpen(): bool
    {
        return filled($this->navigationRoute());
    }

    public function matchesPath(string $path): ?array
    {
        $matches = $this->matchRoutePattern($this->singleRoute(), $this->normalizePath($path));

        if ($matches === null || blank($matches['slug'] ?? null)) {
            return null;
        }

        return [
            'entityCode' => $this->entityCode,
            'slug' => (string) $matches['slug'],
        ];
    }

    public function searchCandidates(string $query, int $limit = 20): iterable
    {
        if (trim($query) === '') {
            return [];
        }

        return Publication::query()
            ->withTranslation()
            ->publiclyVisible()
            ->where('entity_code', $this->entityCode)
            ->where(function (Builder $builder) use ($query): void {
                $like = '%' . $query . '%';

                $builder
                    ->whereTranslationLike('title', $like)
                    ->orWhereTranslationLike('excerpt', $like)
                    ->orWhereHas('translations', function (Builder $translationQuery) use ($like): void {
                        $translationQuery->whereRaw(
                            $this->jsonTextExpression('content', $translationQuery) . ' like ?',
                            [$like],
                        );
                    });
            })
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(max(1, min($limit, 50)))
            ->get()
            ->map(fn (Publication $publication): PhotonSearchPageCandidate => new PhotonSearchPageCandidate(
                route: $this->buildRoute($this->singleRoute(), [
                    'slug' => $publication->slug,
                ]),
                name: $publication->title,
                context: [
                    'entityCode' => $this->entityCode,
                    'slug' => $publication->slug,
                ],
            ))
            ->all();
    }

    public function fallbackDocument(): \Init\Photon\Data\PhotonDocumentData
    {
        return $this->makeDocument('single', [
            [
                'id' => 'publication-article-shell',
                'module' => 'publication-photon',
                'type' => 'publication-article-shell',
                'props' => [
                    'eyebrow' => $this->entityLabel(),
                    'backLabel' => $this->copy('Back to ', 'Назад к ') . $this->pluralLabel(),
                    'showExcerpt' => true,
                    'showCover' => true,
                    'showMeta' => true,
                ],
                'bindings' => [
                    'title' => [
                        'source' => 'publication',
                        'path' => 'title',
                        'mode' => 'write',
                    ],
                    'excerpt' => [
                        'source' => 'publication',
                        'path' => 'excerpt',
                        'mode' => 'write',
                    ],
                    'content' => [
                        'source' => 'publication',
                        'path' => 'content',
                        'mode' => 'write',
                        'adapter' => 'publication-photon::rich-content-json',
                    ],
                    'previewImage' => [
                        'source' => 'publication',
                        'path' => 'previewImage',
                        'mode' => 'write',
                    ],
                    'publishedAt' => [
                        'source' => 'publication',
                        'path' => 'publishedAt',
                        'mode' => 'read',
                    ],
                    'categories' => [
                        'source' => 'publication',
                        'path' => 'categories',
                        'mode' => 'read',
                    ],
                    'archiveHref' => [
                        'source' => 'publication',
                        'path' => 'archiveHref',
                        'mode' => 'read',
                    ],
                    'entityLabel' => [
                        'source' => 'publication',
                        'path' => 'entityLabel',
                        'mode' => 'read',
                    ],
                ],
            ],
        ]);
    }

    public function resolveResources(array $context): array
    {
        $publication = $this->publicationFromContext($context);
        $publication->loadMissing(['terms.taxonomy']);

        $categoryTaxonomyCode = $this->entity()['category_taxonomy_code'];

        $resources = [
            'publication' => [
                'id' => $publication->id,
                'title' => $publication->title,
                'excerpt' => $publication->excerpt,
                'content' => $publication->content,
                'previewImage' => $this->previewImagePayload($publication),
                'publishedAt' => $publication->published_at?->toIso8601String(),
                'categories' => $publication->terms
                    ->filter(fn ($term): bool => $term->taxonomy?->code === $categoryTaxonomyCode)
                    ->values()
                    ->map(fn ($term): array => [
                        'id' => $term->id,
                        'name' => $term->name,
                        'slug' => $term->slug,
                    ])
                    ->all(),
                'archiveHref' => $this->archiveRoute(),
                'entityLabel' => $this->entityLabel(),
            ],
        ];

        if ($this->workspaceUsesOverrides()) {
            $override = $this->workspaceValue($this->resourceWorkspaceKey($context));

            if (is_array($override['publication'] ?? null)) {
                $resources['publication'] = [
                    ...$resources['publication'],
                    ...$override['publication'],
                ];
            }
        }

        return $resources;
    }

    public function persistResources(array $context, array $resources): void
    {
        $payload = $resources['publication'] ?? null;

        if (! is_array($payload)) {
            return;
        }

        if ($this->workspaceUsesOverrides()) {
            $this->putWorkspaceValue($this->resourceWorkspaceKey($context), [
                'publication' => $payload,
            ]);

            return;
        }

        $publication = $this->publicationFromContext($context);
        $currentSlug = $publication->slug;

        app(ProjectorContext::class)->applying(function () use ($publication, $payload, $currentSlug): void {
            $publication->forceFill([
                'title' => (string) ($payload['title'] ?? $publication->title),
                'excerpt' => filled($payload['excerpt'] ?? null)
                    ? (string) $payload['excerpt']
                    : null,
                'content' => $payload['content'] ?? $publication->content,
            ])->save();

            if ($publication->slug !== $currentSlug) {
                $publication->forceFill([
                    'slug' => $currentSlug,
                ])->saveQuietly();
            }
        });

        $this->syncPreviewImage($publication, $payload['previewImage'] ?? null);
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function resourceWorkspaceKey(array $context): string
    {
        return 'resource:publication:' . $this->entityCode . ':' . md5((string) ($context['slug'] ?? ''));
    }

    protected function publicationFromContext(array $context): Publication
    {
        return Publication::query()
            ->withTranslation()
            ->publiclyVisible()
            ->where('entity_code', $this->entityCode)
            ->where('slug', (string) ($context['slug'] ?? ''))
            ->firstOrFail();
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
     * @return array<string, mixed>|null
     */
    protected function previewImagePayload(Publication $publication): ?array
    {
        /** @var Media|null $media */
        $media = $publication->getFirstMedia('preview_image');

        if (! $media instanceof Media) {
            return null;
        }

        return [
            'kind' => 'media',
            'temporaryUploadId' => null,
            'mediaId' => (string) $media->getKey(),
            'url' => $media->getUrl(),
            'previewUrl' => $media->hasGeneratedConversion('thumb')
                ? $media->getUrl('thumb')
                : $media->getUrl(),
            'name' => $media->name,
            'fileName' => $media->file_name,
            'mimeType' => $media->mime_type,
            'size' => (int) $media->size,
            'extension' => $media->extension,
            'width' => $media->getCustomProperty('width'),
            'height' => $media->getCustomProperty('height'),
        ];
    }

    protected function syncPreviewImage(Publication $publication, mixed $value): void
    {
        if (blank($value)) {
            $publication->clearMediaCollection('preview_image');

            return;
        }

        if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
            $publication->clearMediaCollection('preview_image');
            $publication->addMediaFromUrl($value)->toMediaCollection('preview_image');

            return;
        }

        if (! is_array($value)) {
            return;
        }

        $temporaryUploadId = $value['temporaryUploadId'] ?? null;
        $mediaId = $value['mediaId'] ?? null;
        $url = $value['url'] ?? null;

        if (is_string($temporaryUploadId) && filled($temporaryUploadId)) {
            $publication->clearMediaCollection('preview_image');
            $this->temporaryUploadConsumer->consume(
                $temporaryUploadId,
                $publication,
                'preview_image',
            );

            return;
        }

        $currentMedia = $publication->getFirstMedia('preview_image');

        if ($currentMedia instanceof Media && (string) $currentMedia->getKey() === (string) $mediaId) {
            return;
        }

        if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
            $publication->clearMediaCollection('preview_image');
            $publication->addMediaFromUrl($url)->toMediaCollection('preview_image');
        }
    }
}
