<?php

namespace Init\PublicationAi\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Init\PublicationAi\Data\PublicationAiOutlineSectionData;
use Init\PublicationAi\Data\PublicationAiParametersData;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Models\PublicationAiGenerationSection;

class PublicationAiPromptFactory
{
    public function outlineInstructions(): string
    {
        return <<<'TEXT'
You are a senior editorial strategist for a publication CMS.
Produce publication-ready structure and section plans that are concrete, coherent, and useful for later parallel writing.
Prefer specificity, clean scopes, and practical editorial language.
TEXT;
    }

    public function sectionInstructions(): string
    {
        return <<<'TEXT'
You are a senior publication writer.
Write only the body content for the requested section.
Do not repeat the section title.
Return plain text with paragraphs and simple list markers when needed.
Avoid markdown headings, code fences, or meta commentary.
TEXT;
    }

    public function translationInstructions(): string
    {
        return <<<'TEXT'
You are a senior translator-editor for a publication CMS.
Translate the publication faithfully into the requested locale.
Preserve meaning, structure, section order, tone, and editorial sharpness.
Do not add or remove sections, and do not invent new facts.
TEXT;
    }

    public function makeOutlinePrompt(PublicationAiGeneration $generation, PublicationAiParametersData $parameters): string
    {
        $snapshot = $this->sourceSnapshot($generation);

        return trim(implode("\n\n", array_filter([
            'Prepare a detailed outline for the publication below.',
            sprintf('Language: %s', $parameters->locale),
            filled($snapshot['title'] ?? null) ? sprintf('Current title: %s', $snapshot['title']) : null,
            filled($snapshot['excerpt'] ?? null) ? sprintf('Current excerpt: %s', $snapshot['excerpt']) : null,
            sprintf('Entity: %s', (string) ($snapshot['entity_code'] ?? data_get($generation, 'publication.entity_code'))),
            filled($parameters->objective) ? sprintf('Objective: %s', $parameters->objective) : null,
            filled($parameters->audience) ? sprintf('Audience: %s', $parameters->audience) : null,
            sprintf('Temperament: %s', $parameters->temperament),
            filled($parameters->tone) ? sprintf('Tone: %s', $parameters->tone) : null,
            filled($parameters->brandVoice) ? sprintf('Brand voice: %s', $parameters->brandVoice) : null,
            filled($parameters->callToAction) ? sprintf('Call to action: %s', $parameters->callToAction) : null,
            ! empty($parameters->seoKeywords) ? sprintf('SEO keywords: %s', implode(', ', $parameters->seoKeywords)) : null,
            ! empty($parameters->constraints) ? sprintf('Constraints: %s', implode('; ', $parameters->constraints)) : null,
            filled($parameters->sourceNotes) ? sprintf('Source notes: %s', $parameters->sourceNotes) : null,
            filled($parameters->additionalInstructions) ? sprintf('Additional instructions: %s', $parameters->additionalInstructions) : null,
            sprintf('Target length: about %d words total.', $parameters->targetWordCount),
            sprintf('Desired section count: %d.', $parameters->desiredSectionCount),
            sprintf('Include introduction: %s.', $parameters->includeIntroduction ? 'yes' : 'no'),
            sprintf('Include conclusion: %s.', $parameters->includeConclusion ? 'yes' : 'no'),
            $this->existingContentContext((string) ($snapshot['content_text'] ?? '')),
            'Return an improved excerpt and a section plan with short summaries, goals, and target word counts.',
        ])));
    }

    public function makeOutlineSectionPrompt(
        PublicationAiGeneration $generation,
        PublicationAiOutlineSectionData $section,
        int $index,
        string $mode = 'regenerate',
        ?string $comment = null,
    ): string {
        $snapshot = $this->sourceSnapshot($generation);
        $parameters = PublicationAiParametersData::fromArray($generation->parameters ?? []);
        $outline = (array) ($generation->outline ?? []);

        return trim(implode("\n\n", array_filter([
            $mode === 'change'
                ? sprintf('Revise outline section %d according to the editor comment.', $index + 1)
                : sprintf('Regenerate outline section %d from scratch while preserving the article direction.', $index + 1),
            sprintf('Language: %s', $parameters->locale),
            filled($snapshot['title'] ?? null) ? sprintf('Publication title: %s', $snapshot['title']) : null,
            filled($outline['excerpt'] ?? null) ? sprintf('Outline excerpt: %s', $outline['excerpt']) : null,
            sprintf('Current section title: %s', $section->title),
            sprintf('Current section summary: %s', $section->summary),
            filled($section->goal) ? sprintf('Current section goal: %s', $section->goal) : null,
            sprintf('Current target words: %d', $section->targetWords),
            filled($parameters->objective) ? sprintf('Objective: %s', $parameters->objective) : null,
            filled($parameters->audience) ? sprintf('Audience: %s', $parameters->audience) : null,
            filled($parameters->tone) ? sprintf('Tone: %s', $parameters->tone) : null,
            filled($parameters->brandVoice) ? sprintf('Brand voice: %s', $parameters->brandVoice) : null,
            ! empty($parameters->constraints) ? sprintf('Constraints: %s', implode('; ', $parameters->constraints)) : null,
            filled($parameters->additionalInstructions) ? sprintf('Additional instructions: %s', $parameters->additionalInstructions) : null,
            $mode === 'change' && filled($comment) ? sprintf('Editor comment: %s', $comment) : null,
            $this->outlineContext($outline),
            $this->existingContentContext((string) ($snapshot['content_text'] ?? '')),
            'Return only the refreshed section plan item with title, summary, optional goal, and target_words.',
        ])));
    }

    public function makeSectionPrompt(
        PublicationAiGeneration $generation,
        PublicationAiGenerationSection $section,
        string $mode = 'regenerate',
        ?string $comment = null,
    ): string {
        $snapshot = $this->sourceSnapshot($generation);
        $parameters = PublicationAiParametersData::fromArray($generation->parameters ?? []);
        $outline = $generation->outline ?? [];

        return trim(implode("\n\n", array_filter([
            $mode === 'change'
                ? sprintf('Revise section %d according to the editor comment.', $section->position)
                : sprintf('Write section %d of the publication from scratch.', $section->position),
            sprintf('Language: %s', $parameters->locale),
            filled($snapshot['title'] ?? null) ? sprintf('Publication title: %s', $snapshot['title']) : null,
            filled($snapshot['excerpt'] ?? null) ? sprintf('Publication excerpt: %s', $snapshot['excerpt']) : null,
            filled($outline['excerpt'] ?? null) ? sprintf('Planned excerpt: %s', $outline['excerpt']) : null,
            sprintf('Section title: %s', $section->title),
            filled($section->summary) ? sprintf('Section summary: %s', $section->summary) : null,
            filled($section->goal) ? sprintf('Section goal: %s', $section->goal) : null,
            sprintf('Target length for this section: about %d words.', (int) $section->target_words),
            filled($parameters->objective) ? sprintf('Objective: %s', $parameters->objective) : null,
            filled($parameters->audience) ? sprintf('Audience: %s', $parameters->audience) : null,
            filled($parameters->tone) ? sprintf('Tone: %s', $parameters->tone) : null,
            filled($parameters->brandVoice) ? sprintf('Brand voice: %s', $parameters->brandVoice) : null,
            ! empty($parameters->constraints) ? sprintf('Constraints: %s', implode('; ', $parameters->constraints)) : null,
            filled($parameters->additionalInstructions) ? sprintf('Additional instructions: %s', $parameters->additionalInstructions) : null,
            $mode === 'change' && filled($comment) ? sprintf('Editor comment: %s', $comment) : null,
            $mode === 'change' && filled($section->body) ? sprintf('Current section body:\n%s', Str::limit($section->body, 8000)) : null,
            $this->outlineContext($outline),
            $this->otherSectionsContext($generation, $section),
            $this->existingContentContext((string) ($snapshot['content_text'] ?? '')),
            'Return only the section body. Keep transitions natural and avoid generic filler.',
        ])));
    }

    /**
     * @param array<string, mixed> $source
     */
    public function makePublicationTranslationPrompt(array $source, string $sourceLocale, string $targetLocale): string
    {
        $sections = collect((array) ($source['sections'] ?? []))
            ->values()
            ->map(function (array $section, int $index): string {
                return trim(implode("\n", array_filter([
                    sprintf('%d. %s', $index + 1, (string) ($section['title'] ?? 'Section')),
                    filled($section['body'] ?? null) ? sprintf("Body:\n%s", trim((string) $section['body'])) : null,
                ])));
            })
            ->filter()
            ->implode("\n\n");

        return trim(implode("\n\n", array_filter([
            sprintf('Translate this publication from locale [%s] to locale [%s].', $sourceLocale, $targetLocale),
            filled($source['title'] ?? null) ? sprintf('Source title: %s', $source['title']) : null,
            filled($source['excerpt'] ?? null) ? sprintf('Source excerpt: %s', $source['excerpt']) : null,
            $sections !== '' ? "Source sections:\n{$sections}" : null,
            'Return the translated title, optional excerpt, and the same section structure with translated titles and bodies.',
        ])));
    }

    protected function existingContentContext(string $text): ?string
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        return "Existing content context:\n" . Str::limit($text, 6000);
    }

    /**
     * @param array<string, mixed> $outline
     */
    protected function outlineContext(array $outline): ?string
    {
        $sections = array_values(array_filter((array) ($outline['sections'] ?? []), 'is_array'));

        if ($sections === []) {
            return null;
        }

        $lines = [];

        foreach ($sections as $index => $item) {
            $lines[] = sprintf(
                '%d. %s — %s',
                $index + 1,
                (string) ($item['title'] ?? 'Section'),
                (string) ($item['summary'] ?? ''),
            );
        }

        return "Approved outline:\n" . implode("\n", $lines);
    }

    protected function otherSectionsContext(PublicationAiGeneration $generation, PublicationAiGenerationSection $section): ?string
    {
        $otherSections = $generation->sections
            ->filter(fn (PublicationAiGenerationSection $item): bool => $item->getKey() !== $section->getKey())
            ->values();

        if ($otherSections->isEmpty()) {
            return null;
        }

        $lines = $otherSections->map(function (PublicationAiGenerationSection $item): string {
            $summary = trim((string) $item->summary);
            $bodyPreview = trim((string) Str::limit((string) $item->body, 500));

            return trim(implode("\n", array_filter([
                sprintf('%d. %s', $item->position, $item->title),
                $summary !== '' ? sprintf('Summary: %s', $summary) : null,
                $bodyPreview !== '' ? sprintf('Body preview: %s', $bodyPreview) : null,
            ])));
        })->filter()->implode("\n\n");

        return $lines !== '' ? "Other section context:\n{$lines}" : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function sourceSnapshot(PublicationAiGeneration $generation): array
    {
        return (array) ($generation->source_snapshot ?? []);
    }
}
