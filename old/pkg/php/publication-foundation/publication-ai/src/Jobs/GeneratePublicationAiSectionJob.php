<?php

namespace Init\PublicationAi\Jobs;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Init\PublicationAi\Actions\GeneratePublicationAiSectionAction;
use Init\PublicationAi\Models\PublicationAiGenerationSection;

class GeneratePublicationAiSectionJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $sectionId,
        public string $mode = 'regenerate',
        public ?string $comment = null,
    ) {
    }

    public function handle(GeneratePublicationAiSectionAction $action): void
    {
        $section = PublicationAiGenerationSection::query()
            ->with('generation.publication', 'generation.sections')
            ->findOrFail($this->sectionId);

        $action->handle($section, $this->mode, $this->comment);
    }
}
