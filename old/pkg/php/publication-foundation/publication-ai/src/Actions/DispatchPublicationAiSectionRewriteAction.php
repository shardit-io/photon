<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Jobs\GeneratePublicationAiSectionJob;
use Init\PublicationAi\Models\PublicationAiGenerationSection;

class DispatchPublicationAiSectionRewriteAction
{
    public function handle(PublicationAiGenerationSection $section, string $mode = 'regenerate', ?string $comment = null): PublicationAiGenerationSection
    {
        $section->loadMissing('generation');

        $section->forceFill([
            'status' => PublicationAiSectionStatus::PENDING,
            'body' => null,
            'usage' => null,
            'costs' => null,
            'error' => null,
            'started_at' => null,
            'completed_at' => null,
            'failed_at' => null,
        ])->save();

        $section->generation->forceFill([
            'status' => PublicationAiGenerationStatus::SECTIONS_QUEUED,
            'completed_at' => null,
            'error' => null,
            'failed_at' => null,
            'rich_content' => null,
            'compiled_content' => null,
        ])->save();

        GeneratePublicationAiSectionJob::dispatch($section->getKey(), $mode, $comment)
            ->onQueue(config('publication-ai.queue'));

        return $section->fresh();
    }
}
