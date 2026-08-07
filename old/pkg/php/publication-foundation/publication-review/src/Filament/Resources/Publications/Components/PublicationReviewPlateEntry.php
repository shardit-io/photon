<?php

namespace Init\PublicationReview\Filament\Resources\Publications\Components;

use Filament\Schemas\Components\View;
use Init\Publication\Models\Publication;
use Init\Review\Filament\Resources\Reviews\ReviewResource;

class PublicationReviewPlateEntry
{
    public static function make(): View
    {
        return View::make('publication-review::filament.publications.review-plate')
            ->viewData(function (?Publication $record): array {
                $rating = $record?->rating()->first();
                $reviewsCount = (int) ($rating?->reviews_count ?? 0);
                $averageRating = $rating?->average_rating;
                $hasReviews = $reviewsCount > 0;
                $isReady = filled($record?->getKey());

                $url = null;

                if ($isReady) {
                    $url = $hasReviews
                        ? static::reviewsIndexUrl((string) $record->getKey())
                        : static::createReviewUrl((string) $record->getKey());
                }

                return [
                    'publication' => $record,
                    'reviewsCount' => $reviewsCount,
                    'averageRating' => $averageRating,
                    'statusLabel' => $hasReviews
                        ? sprintf('%s / 5', number_format((float) $averageRating, 1))
                        : 'Нет отзывов',
                    'actionLabel' => $hasReviews
                        ? sprintf('Опубликовано отзывов: %d', $reviewsCount)
                        : 'Создать первый отзыв',
                    'buttonLabel' => $hasReviews ? 'Открыть отзывы' : 'Создать отзыв',
                    'url' => $url,
                    'isReady' => $isReady,
                ];
            });
    }

    protected static function createReviewUrl(string $publicationId): string
    {
        return ReviewResource::getUrl('create') . '?' . http_build_query([
            'subject_type' => Publication::class,
            'subject_id' => $publicationId,
        ]);
    }

    protected static function reviewsIndexUrl(string $publicationId): string
    {
        return ReviewResource::getUrl('index') . '?' . http_build_query([
            'tableFilters' => [
                'subject_type' => ['value' => Publication::class],
                'subject_id' => ['value' => $publicationId],
            ],
        ]);
    }
}
