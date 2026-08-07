<?php

namespace Init\PublicationAi\Actions;

use Illuminate\Support\Facades\Bus;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Jobs\GeneratePublicationAiSectionJob;
use Init\PublicationAi\Models\PublicationAiGeneration;

class DispatchPublicationAiSectionsAction
{
    public function handle(PublicationAiGeneration $generation): PublicationAiGeneration
    {
        $generation->loadMissing('sections');

        if ($generation->sections->isEmpty()) {
            throw new \RuntimeException('Approve an outline before generating sections.');
        }

        $jobs = [];

        foreach ($generation->sections as $section) {
            if ($section->status === PublicationAiSectionStatus::COMPLETED) {
                continue;
            }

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

            $jobs[] = new GeneratePublicationAiSectionJob($section->getKey());
        }

        if ($jobs === []) {
            return $generation;
        }

        $batch = Bus::batch($jobs)
            ->name(sprintf('publication-ai:%s', $generation->getKey()))
            ->allowFailures()
            ->onQueue(config('publication-ai.queue'))
            ->dispatch();

        $generation->forceFill([
            'status' => PublicationAiGenerationStatus::SECTIONS_QUEUED,
            'batch_id' => $batch->id,
            'generation_started_at' => now(),
            'completed_at' => null,
            'error' => null,
            'failed_at' => null,
        ])->save();

        return $generation->fresh('sections');
    }
}
