<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Data\PublicationAiOutlineData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;

class UpdatePublicationAiOutlineAction
{
    /**
     * @param array<string, mixed> $outlineData
     */
    public function handle(PublicationAiGeneration $generation, array $outlineData): PublicationAiGeneration
    {
        $outline = PublicationAiOutlineData::fromArray($outlineData);

        $generation->forceFill([
            'outline' => $outline->toArray(),
            'status' => $generation->sections()->exists()
                ? $generation->status
                : PublicationAiGenerationStatus::OUTLINE_PENDING_APPROVAL,
            'error' => null,
            'failed_at' => null,
        ])->save();

        if (! $generation->sections()->exists()) {
            return $generation->fresh('sections');
        }

        $generation->load('sections');

        foreach ($outline->sections as $index => $section) {
            $existingSection = $generation->sections->firstWhere('position', $index + 1);

            if (! $existingSection) {
                $generation->sections()->create([
                    'status' => PublicationAiSectionStatus::PENDING,
                    'position' => $index + 1,
                    'title' => $section->title,
                    'summary' => $section->summary,
                    'goal' => $section->goal,
                    'target_words' => $section->targetWords,
                ]);

                continue;
            }

            $existingSection->forceFill([
                'title' => $section->title,
                'summary' => $section->summary,
                'goal' => $section->goal,
                'target_words' => $section->targetWords,
            ])->save();
        }

        $extraSections = $generation->sections->filter(
            fn ($section) => $section->position > count($outline->sections),
        );

        if ($extraSections->isNotEmpty()) {
            $generation->sections()->whereKey($extraSections->pluck('id'))->delete();
        }

        return $generation->fresh('sections');
    }
}
