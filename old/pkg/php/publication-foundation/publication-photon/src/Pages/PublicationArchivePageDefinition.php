<?php

namespace Init\PublicationPhoton\Pages;

use Init\Publication\Models\Publication;
use Init\Photon\Pages\Contracts\PhotonSearchablePageDefinition;
use Init\Photon\Search\Support\PhotonSearchPageCandidate;

class PublicationArchivePageDefinition extends AbstractPublicationPhotonPageDefinition implements PhotonSearchablePageDefinition
{
    public function key(): string
    {
        return 'publication:' . $this->entityCode . ':archive';
    }

    public function name(): string
    {
        return $this->entityLabel() . ' ' . $this->copy('Archive', 'Архив');
    }

    public function description(): ?string
    {
        return $this->copy(
            'Template-owned archive intro with live publication cards for the current entity.',
            'Вступление архива живет в шаблоне, а карточки остаются связаны с живыми публикациями этой сущности.',
        );
    }

    public function kind(): string
    {
        return 'page';
    }

    public function routePattern(): string
    {
        return $this->archiveRoute();
    }

    public function navigationRoute(): ?string
    {
        return $this->archiveRoute();
    }

    public function canOpen(): bool
    {
        return true;
    }

    public function matchesPath(string $path): ?array
    {
        return $this->normalizePath($path) === $this->archiveRoute()
            ? ['entityCode' => $this->entityCode]
            : null;
    }

    public function searchCandidates(string $query, int $limit = 20): iterable
    {
        return [
            new PhotonSearchPageCandidate(
                route: $this->archiveRoute(),
                name: $this->name(),
                context: ['entityCode' => $this->entityCode],
            ),
        ];
    }

    public function fallbackDocument(): \Init\Photon\Data\PhotonDocumentData
    {
        return $this->makeDocument('archive', [
            [
                'id' => 'publication-archive-feed',
                'module' => 'publication-photon',
                'type' => 'publication-archive-feed',
                'props' => [
                    'eyebrow' => $this->entityLabel(),
                    'title' => $this->pluralLabel(),
                    'body' => $this->copy(
                        'Archive layout lives in the shared template, while cards stay connected to live publication records for this entity.',
                        'Архивный layout живет в общем шаблоне, а карточки остаются связаны с живыми публикациями этой сущности.',
                    ),
                    'emptyTitle' => $this->copy('No publications yet', 'Публикаций пока нет'),
                    'emptyBody' => $this->copy(
                        'Publish the first record to unlock this archive page.',
                        'Опубликуйте первую запись, чтобы открыть эту страницу архива.',
                    ),
                    'columns' => 3,
                    'showExcerpt' => true,
                    'showImage' => true,
                ],
                'bindings' => [
                    'items' => [
                        'source' => 'publicationArchive',
                        'path' => 'items',
                        'mode' => 'read',
                    ],
                ],
            ],
        ]);
    }

    public function resolveResources(array $context): array
    {
        $items = Publication::query()
            ->publiclyVisible()
            ->where('entity_code', $this->entityCode)
            ->with(['terms.taxonomy'])
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(12)
            ->get()
            ->map(function (Publication $publication): array {
                return [
                    'id' => $publication->id,
                    'title' => $publication->title,
                    'slug' => $publication->slug,
                    'excerpt' => $publication->excerpt,
                    'href' => $this->buildRoute($this->singleRoute(), [
                        'slug' => $publication->slug,
                    ]),
                    'publishedAt' => $publication->published_at?->toIso8601String(),
                    'previewImage' => $publication->getFirstMediaUrl('preview_image') ?: null,
                ];
            })
            ->all();

        return [
            'publicationArchive' => [
                'items' => $items,
            ],
        ];
    }
}
