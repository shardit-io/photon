<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Data\PublicationAiOutlineData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;

class ApprovePublicationAiOutlineAction
{
    public function handle(PublicationAiGeneration $generation): PublicationAiGeneration
    {
        $outline = PublicationAiOutlineData::fromArray($generation->outline);

        if ($outline->sections === []) {
            throw new \RuntimeException('Outline must contain sections before approval.');
        }

        $generation->sections()->delete();

        foreach ($outline->sections as $index => $section) {
            $generation->sections()->create([
                'status' => PublicationAiSectionStatus::PENDING,
                'position' => $index + 1,
                'title' => $section->title,
                'summary' => $section->summary,
                'goal' => $section->goal,
                'target_words' => $section->targetWords,
            ]);
        }

        $generation->forceFill([
            'status' => PublicationAiGenerationStatus::OUTLINE_APPROVED,
            'outline_approved_at' => now(),
            'error' => null,
            'failed_at' => null,
            'batch_id' => null,
            'rich_content' => null,
            'compiled_content' => null,
        ])->save();

        return $generation->fresh('sections');
    }
}
