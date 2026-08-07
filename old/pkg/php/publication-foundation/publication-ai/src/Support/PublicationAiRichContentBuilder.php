<?php

namespace Init\PublicationAi\Support;

use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Models\PublicationAiGenerationSection;

class PublicationAiRichContentBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function buildDocument(PublicationAiGeneration $generation): array
    {
        return $this->buildDocumentFromSections($generation->sections
            ->map(fn (PublicationAiGenerationSection $section): array => [
                'title' => (string) $section->title,
                'body' => (string) $section->body,
            ])
            ->all());
    }

    public function compileText(PublicationAiGeneration $generation): string
    {
        return $this->compileTextFromSections($generation->sections
            ->map(fn (PublicationAiGenerationSection $section): array => [
                'title' => (string) $section->title,
                'body' => (string) $section->body,
            ])
            ->all());
    }

    /**
     * @param array<int, array{title: string, body: string}> $sections
     * @return array<string, mixed>
     */
    public function buildDocumentFromSections(array $sections): array
    {
        $nodes = [];

        foreach ($sections as $section) {
            $body = trim((string) ($section['body'] ?? ''));

            if ($body === '') {
                continue;
            }

            $title = trim((string) ($section['title'] ?? ''));

            if ($title !== '') {
                $nodes[] = $this->headingNode($title, 2);
            }

            foreach ($this->parseBlocks($body) as $node) {
                $nodes[] = $node;
            }
        }

        return [
            'type' => 'doc',
            'content' => $nodes,
        ];
    }

    /**
     * @param array<int, array{title: string, body: string}> $sections
     */
    public function compileTextFromSections(array $sections): string
    {
        return trim(collect($sections)
            ->map(function (array $section): string {
                return trim(sprintf(
                    "%s\n\n%s",
                    trim((string) ($section['title'] ?? '')),
                    trim((string) ($section['body'] ?? '')),
                ));
            })
            ->filter()
            ->implode("\n\n"));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseBlocks(string $text): array
    {
        $blocks = preg_split("/\n\s*\n/", trim($text)) ?: [];
        $nodes = [];

        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', preg_split("/\r?\n/", trim($block)) ?: [])));

            if ($lines === []) {
                continue;
            }

            if ($this->isBulletList($lines)) {
                $nodes[] = [
                    'type' => 'bulletList',
                    'content' => array_map(fn (string $line): array => [
                        'type' => 'listItem',
                        'content' => [
                            $this->paragraphNode(ltrim(substr($line, 1))),
                        ],
                    ], $lines),
                ];

                continue;
            }

            if ($this->isOrderedList($lines)) {
                $nodes[] = [
                    'type' => 'orderedList',
                    'content' => array_map(fn (string $line): array => [
                        'type' => 'listItem',
                        'content' => [
                            $this->paragraphNode(trim((string) preg_replace('/^\d+\.\s*/', '', $line))),
                        ],
                    ], $lines),
                ];

                continue;
            }

            if ($this->isBlockquote($lines)) {
                $nodes[] = [
                    'type' => 'blockquote',
                    'content' => [
                        $this->paragraphNode(trim(implode(' ', array_map(
                            static fn (string $line): string => ltrim(substr($line, 1)),
                            $lines,
                        )))),
                    ],
                ];

                continue;
            }

            $nodes[] = $this->paragraphNode(implode(' ', $lines));
        }

        return $nodes;
    }

    protected function isBulletList(array $lines): bool
    {
        return collect($lines)->every(static fn (string $line): bool => str_starts_with($line, '- ') || str_starts_with($line, '* '));
    }

    protected function isOrderedList(array $lines): bool
    {
        return collect($lines)->every(static fn (string $line): bool => (bool) preg_match('/^\d+\.\s+/', $line));
    }

    protected function isBlockquote(array $lines): bool
    {
        return collect($lines)->every(static fn (string $line): bool => str_starts_with($line, '>'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function headingNode(string $text, int $level): array
    {
        return [
            'type' => 'heading',
            'attrs' => [
                'level' => $level,
            ],
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function paragraphNode(string $text): array
    {
        return [
            'type' => 'paragraph',
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
        ];
    }
}
