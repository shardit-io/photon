<?php

namespace Init\PublicationSeo\Filament\Resources\Publications\Components;

use Filament\Schemas\Components\View;
use Init\Publication\Models\Publication;
use Init\Seo\Services\SeoMetaResourceTemplateResolver;

class PublicationSeoPlateEntry
{
    public static function make(): View
    {
        return View::make('publication-seo::filament.publications.seo-plate')
            ->columnSpan(1)
            ->viewData(function (?Publication $record): array {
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
