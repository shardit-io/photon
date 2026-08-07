<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Data\PublicationAiParametersData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiRichContentBuilder;

class ApplyPublicationAiGenerationToPublicationAction
{
    public function __construct(
        protected PublicationAiRichContentBuilder $builder,
    ) {
    }

    public function handle(PublicationAiGeneration $generation): PublicationAiGeneration
    {
        $generation->loadMissing('publication', 'sections');

        $publication = $generation->publication;

        if (! $publication) {
            throw new \RuntimeException('Publication not found for AI apply step.');
        }

        if ($generation->status !== PublicationAiGenerationStatus::COMPLETED) {
            throw new \RuntimeException('Only completed generations can be applied.');
        }

        $richContent = $generation->rich_content ?: $this->builder->buildDocument($generation);
        $outline = (array) ($generation->outline ?? []);
        $parameters = PublicationAiParametersData::fromArray((array) ($generation->parameters ?? []));
        $meta = (array) ($publication->meta ?? []);
        $meta['publication_ai'] = [
            'generation_id' => $generation->getKey(),
            'applied_at' => now()->toIso8601String(),
            'estimated_total_cost' => data_get($generation->costs, 'total.estimated_total'),
            'currency' => data_get($generation->costs, 'total.currency'),
        ];

        $localized = $publication->translateOrNew($parameters->locale);
        $localized->title = filled($localized->title) ? $localized->title : ($outline['title'] ?? null);
        $localized->excerpt = filled($localized->excerpt) ? $localized->excerpt : ($outline['excerpt'] ?? null);
        $localized->content = $richContent;

        $publication->forceFill([
            'meta' => $meta,
        ])->save();

        $generation->forceFill([
            'rich_content' => $richContent,
            'compiled_content' => $generation->compiled_content ?: $this->builder->compileText($generation),
        ])->save();

        return $generation->fresh('publication', 'sections');
    }
}
