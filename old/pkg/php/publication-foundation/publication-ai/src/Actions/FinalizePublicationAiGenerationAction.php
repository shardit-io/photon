<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiRichContentBuilder;
use Init\PublicationAi\Support\PublicationAiUsageCalculator;

class FinalizePublicationAiGenerationAction
{
    public function __construct(
        protected PublicationAiUsageCalculator $usageCalculator,
        protected PublicationAiRichContentBuilder $richContentBuilder,
    ) {
    }

    public function handle(PublicationAiGeneration $generation): PublicationAiGeneration
    {
        $generation->loadMissing('sections');

        $outlineUsage = (array) data_get($generation->usage, 'outline', []);
        $outlineCosts = (array) data_get($generation->costs, 'outline', []);
        $sectionsUsage = $this->usageCalculator->mergeUsage($generation->sections->pluck('usage'));
        $sectionsCosts = $this->usageCalculator->mergeCosts($generation->sections->pluck('costs'));

        $usage = [
            'outline' => $outlineUsage,
            'sections' => $sectionsUsage,
            'total' => $this->usageCalculator->mergeUsage([$outlineUsage, $sectionsUsage]),
        ];

        $costs = [
            'outline' => $outlineCosts,
            'sections' => $sectionsCosts,
            'total' => $this->usageCalculator->mergeCosts([$outlineCosts, $sectionsCosts]),
        ];

        $update = [
            'usage' => $usage,
            'costs' => $costs,
        ];

        if ($generation->sections->isNotEmpty()) {
            if ($generation->sections->every(fn ($section) => $section->status === PublicationAiSectionStatus::COMPLETED)) {
                $update['status'] = PublicationAiGenerationStatus::COMPLETED;
                $update['completed_at'] = now();
                $update['rich_content'] = $this->richContentBuilder->buildDocument($generation);
                $update['compiled_content'] = $this->richContentBuilder->compileText($generation);
            } elseif ($generation->sections->contains(fn ($section) => $section->status === PublicationAiSectionStatus::FAILED)) {
                $update['status'] = PublicationAiGenerationStatus::FAILED;
                $update['failed_at'] = now();
            } elseif ($generation->sections->contains(fn ($section) => $section->status === PublicationAiSectionStatus::GENERATING)) {
                $update['status'] = PublicationAiGenerationStatus::GENERATING_SECTIONS;
            }
        }

        $generation->forceFill($update)->save();

        return $generation->fresh('sections');
    }
}
