<?php

namespace Init\PublicationAi\Filament\Resources\Publications\Components;

use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Schema;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Filament\Pages\PublicationAiWorkspace;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;

class PublicationAiPlateEntry
{
    public static function make(): View
    {
        return View::make('publication-ai::filament.publications.ai-plate')
            ->columnSpan(1)
            ->viewData(function (?Publication $record, PublicationAiConfig $config): array {
                $tablesReady = Schema::hasTable('publication_ai_generations')
                    && Schema::hasTable('publication_ai_generation_sections');

                $generation = $record && $tablesReady
                    ? PublicationAiGeneration::query()
                        ->with('sections')
                        ->where('publication_id', $record->getKey())
                        ->latest('created_at')
                        ->first()
                    : null;

                return [
                    'publication' => $record,
                    'generation' => $generation,
                    'statusLabel' => ! $tablesReady
                        ? 'Нужны миграции AI'
                        : ($generation?->status?->label() ?? 'Не запускался'),
                    'actionLabel' => $generation
                        ? sprintf(
                            '%s · %d секций',
                            $config->targetLabel((string) $generation->section_target),
                            $generation->sections->count(),
                        )
                        : (! $tablesReady
                            ? 'Сначала запусти миграции publication-ai.'
                            : 'Открыть AI workspace'),
                    'url' => $record && $tablesReady ? PublicationAiWorkspace::getUrl(['record' => $record]) : null,
                    'isReady' => $tablesReady && filled($record?->getKey()),
                ];
            });
    }
}
