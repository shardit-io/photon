<?php

namespace Init\TaxonomySeo\Filament\Resources\TaxonomyTerms\Components;

use Filament\Schemas\Components\View;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;
use Init\Taxonomy\Models\TaxonomyTerm;

class TaxonomyTermSeoPlateEntry
{
    public static function make(): View
    {
        return View::make('taxonomy-seo::filament.taxonomy-terms.seo-plate')
            ->columnSpan(1)
            ->viewData(function (?TaxonomyTerm $record): array {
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
