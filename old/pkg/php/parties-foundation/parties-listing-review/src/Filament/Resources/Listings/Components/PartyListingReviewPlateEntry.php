<?php

namespace Init\Parties\Listing\Review\Filament\Resources\Listings\Components;

use Filament\Schemas\Components\View;
use Init\Parties\Listing\Models\PartyListing;
use Init\Review\Filament\Resources\Reviews\ReviewResource;

class PartyListingReviewPlateEntry
{
    public static function make(): View
    {
        return View::make('parties-listing-review::filament.listings.review-plate')
            ->viewData(function (?PartyListing $record): array {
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
                    'listing' => $record,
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

    protected static function createReviewUrl(string $listingId): string
    {
        return ReviewResource::getUrl('create') . '?' . http_build_query([
            'subject_type' => PartyListing::class,
            'subject_id' => $listingId,
        ]);
    }

    protected static function reviewsIndexUrl(string $listingId): string
    {
        return ReviewResource::getUrl('index') . '?' . http_build_query([
            'tableFilters' => [
                'subject_type' => ['value' => PartyListing::class],
                'subject_id' => ['value' => $listingId],
            ],
        ]);
    }
}
