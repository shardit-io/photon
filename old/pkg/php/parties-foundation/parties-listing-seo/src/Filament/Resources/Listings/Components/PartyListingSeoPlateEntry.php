<?php

namespace Init\Parties\Listing\Seo\Filament\Resources\Listings\Components;

use Filament\Schemas\Components\View;
use Init\Parties\Listing\Models\PartyListing;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;

class PartyListingSeoPlateEntry
{
    public static function make(): View
    {
        return View::make('parties-listing-seo::filament.listings.seo-plate')
            ->columnSpan(1)
            ->viewData(function (?PartyListing $record): array {
                $isReady = filled($record?->getKey());
                $seoMeta = $isReady ? $record->seoMeta()->with('resourceTemplate')->first() : null;
                $defaultTemplate = $isReady
                    ? app(SeoMetaResourceTemplateResolver::class)->findDefaultForResource($record)
                    : null;

                $hasSeoMeta = $seoMeta !== null;
                $templateName = $seoMeta?->resourceTemplate?->name
                    ?? $defaultTemplate?->name
                    ?? null;

                return [
                    'isReady' => $isReady,
                    'title' => 'SEO',
                    'statusLabel' => $hasSeoMeta
                        ? 'Есть мета'
                        : ($templateName ? 'Есть шаблон' : 'Не настроено'),
                    'actionLabel' => $templateName
                        ? 'Шаблон: ' . $templateName
                        : 'Открой секцию SEO ниже',
                    'url' => null,
                ];
            });
    }
}
