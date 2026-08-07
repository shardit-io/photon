<?php

namespace Init\PublicationAi\Actions;

use Init\PublicationAi\Models\PublicationAiGenerationSection;

class AppendPublicationAiSectionStreamAction
{
    public function handle(PublicationAiGenerationSection $section, string $delta): PublicationAiGenerationSection
    {
        if ($delta === '') {
            return $section;
        }

        $section->body = ($section->body ?? '') . $delta;
        $section->save();

        return $section;
    }
}
