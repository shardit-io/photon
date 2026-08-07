<?php

namespace Init\PublicationAi\Support;

use Illuminate\Support\Collection;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;

class PublicationAiSourceSnapshotFactory
{
    /**
     * @return array<string, mixed>
     */
    public function makeGenerationSnapshot(Publication $publication, string $requestedLocale): array
    {
        $translation = $publication->getTranslation($requestedLocale, false);
        $resolvedLocale = $translation?->getAttribute('locale');
        $content = $translation?->getAttribute('content');

        return [
            'requested_locale' => $requestedLocale,
            'resolved_locale' => is_string($resolvedLocale) && $resolvedLocale !== '' ? $resolvedLocale : $requestedLocale,
            'title' => $this->normalizeNullableText($translation?->getAttribute('title')),
            'excerpt' => $this->normalizeNullableText($translation?->getAttribute('excerpt')),
            'entity_code' => $publication->entity_code,
            'content' => is_array($content) ? $content : null,
            'content_text' => is_array($content) ? $this->compileTextFromSections($this->extractSectionsFromDocument($content, (string) ($translation?->getAttribute('title') ?? ''))) : '',
            'status' => $publication->status?->value ?? $publication->getRawOriginal('status'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function makeTranslationSource(Publication $publication, string $sourceLocale, ?PublicationAiGeneration $generation = null): array
    {
        if (
            $generation
            && $generation->status === PublicationAiGenerationStatus::COMPLETED
            && (string) data_get($generation->parameters, 'locale') === $sourceLocale
        ) {
            $generation->loadMissing('sections');

            $sections = $generation->sections
                ->map(fn ($section): array => [
                    'title' => trim((string) $section->title),
                    'body' => trim((string) $section->body),
                ])
                ->filter(fn (array $section): bool => $section['title'] !== '' || $section['body'] !== '')
                ->values()
                ->all();

            if ($sections !== []) {
                return [
                    'requested_locale' => $sourceLocale,
                    'resolved_locale' => $sourceLocale,
                    'title' => $this->normalizeNullableText(data_get($generation->outline, 'title')) ?? $this->translationAttribute($publication, $sourceLocale, 'title'),
                    'excerpt' => $this->normalizeNullableText(data_get($generation->outline, 'excerpt')) ?? $this->translationAttribute($publication, $sourceLocale, 'excerpt'),
                    'sections' => $sections,
                    'content_text' => $this->compileTextFromSections($sections),
                ];
            }
        }

        $translation = $publication->getTranslation($sourceLocale, false);

        if (! $translation) {
            throw new \RuntimeException(sprintf(
                'Source locale [%s] does not have publication content yet.',
                $sourceLocale
            ));
        }

        $title = $this->normalizeNullableText($translation->getAttribute('title'));
        $excerpt = $this->normalizeNullableText($translation->getAttribute('excerpt'));
        $content = $translation->getAttribute('content');
        $sections = is_array($content)
            ? $this->extractSectionsFromDocument($content, $title ?? 'Content')
            : [];

        if ($sections === []) {
            $plainText = is_string($content) ? trim($content) : '';

            if ($plainText !== '') {
                $sections = [[
                    'title' => $title ?? 'Content',
                    'body' => $plainText,
                ]];
            }
        }

        if ($sections === []) {
            throw new \RuntimeException(sprintf(
                'Source locale [%s] has no translatable content blocks yet.',
                $sourceLocale
            ));
        }

        return [
            'requested_locale' => $sourceLocale,
            'resolved_locale' => (string) ($translation->getAttribute('locale') ?? $sourceLocale),
            'title' => $title,
            'excerpt' => $excerpt,
            'sections' => $sections,
            'content_text' => $this->compileTextFromSections($sections),
        ];
    }

    public function hasTranslationSource(Publication $publication, string $sourceLocale, ?PublicationAiGeneration $generation = null): bool
    {
        try {
            $this->makeTranslationSource($publication, $sourceLocale, $generation);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $document
     * @return array<int, array{title: string, body: string}>
     */
    public function extractSectionsFromDocument(array $document, string $fallbackTitle = 'Content'): array
    {
        $nodes = array_values(array_filter((array) ($document['content'] ?? []), 'is_array'));
        $sections = [];
        $currentTitle = null;
        $currentBlocks = [];
        $preambleBlocks = [];

        $flushCurrent = function () use (&$sections, &$currentTitle, &$currentBlocks): void {
            if ($currentTitle === null) {
                return;
            }

            $body = trim(implode("\n\n", array_values(array_filter($currentBlocks, static fn (string $block): bool => trim($block) !== ''))));

            $sections[] = [
                'title' => $currentTitle,
                'body' => $body,
            ];

            $currentTitle = null;
            $currentBlocks = [];
        };

        foreach ($nodes as $node) {
            if (($node['type'] ?? null) === 'heading' && (int) data_get($node, 'attrs.level', 0) === 2) {
                $flushCurrent();
                $currentTitle = $this->renderInlineText((array) ($node['content'] ?? []));
                continue;
            }

            $block = trim($this->renderBlock($node));

            if ($block === '') {
                continue;
            }

            if ($currentTitle === null) {
                $preambleBlocks[] = $block;
                continue;
            }

            $currentBlocks[] = $block;
        }

        $flushCurrent();

        if ($sections === [] && $preambleBlocks !== []) {
            return [[
                'title' => $fallbackTitle !== '' ? $fallbackTitle : 'Content',
                'body' => trim(implode("\n\n", $preambleBlocks)),
            ]];
        }

        if ($sections !== [] && $preambleBlocks !== []) {
            $sections[0]['body'] = trim(implode("\n\n", array_filter([
                implode("\n\n", $preambleBlocks),
                $sections[0]['body'],
            ])));
        }

        return array_values(array_filter($sections, static fn (array $section): bool => $section['title'] !== '' || $section['body'] !== ''));
    }

    protected function renderBlock(array $node): string
    {
        return match ($node['type'] ?? null) {
            'paragraph' => $this->renderInlineText((array) ($node['content'] ?? [])),
            'heading' => $this->renderInlineText((array) ($node['content'] ?? [])),
            'blockquote' => collect((array) ($node['content'] ?? []))
                ->map(fn (array $child): string => '> ' . trim($this->renderBlock($child)))
                ->filter()
                ->implode("\n"),
            'bulletList' => $this->renderList($node, ordered: false),
            'orderedList' => $this->renderList($node, ordered: true),
            'listItem' => collect((array) ($node['content'] ?? []))
                ->map(fn (array $child): string => trim($this->renderBlock($child)))
                ->filter()
                ->implode("\n"),
            default => '',
        };
    }

    protected function renderList(array $node, bool $ordered): string
    {
        return collect((array) ($node['content'] ?? []))
            ->values()
            ->map(function (array $item, int $index) use ($ordered): string {
                $prefix = $ordered ? sprintf('%d. ', $index + 1) : '- ';
                $body = trim($this->renderBlock($item));

                return $body !== '' ? $prefix . $body : '';
            })
            ->filter()
            ->implode("\n");
    }

    /**
     * @param array<int, array<string, mixed>> $content
     */
    protected function renderInlineText(array $content): string
    {
        return trim(collect($content)
            ->map(function (array $node): string {
                return match ($node['type'] ?? null) {
                    'text' => (string) ($node['text'] ?? ''),
                    'hardBreak' => "\n",
                    default => $this->renderInlineText((array) ($node['content'] ?? [])),
                };
            })
            ->implode(''));
    }

    /**
     * @param array<int, array{title: string, body: string}> $sections
     */
    protected function compileTextFromSections(array $sections): string
    {
        return trim(Collection::make($sections)
            ->map(function (array $section): string {
                return trim(implode("\n\n", array_filter([
                    trim($section['title'] ?? ''),
                    trim($section['body'] ?? ''),
                ])));
            })
            ->filter()
            ->implode("\n\n"));
    }

    protected function translationAttribute(Publication $publication, string $locale, string $attribute): ?string
    {
        return $this->normalizeNullableText($publication->getTranslation($locale, false)?->getAttribute($attribute));
    }

    protected function normalizeNullableText(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }
}
