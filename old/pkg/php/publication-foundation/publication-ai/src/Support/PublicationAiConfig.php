<?php

namespace Init\PublicationAi\Support;

use Init\Publication\Models\Publication;

class PublicationAiConfig
{
    public function __construct(
        protected PublicationAiLocaleOptions $locales,
        protected PublicationAiSourceSnapshotFactory $snapshots,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultsFor(Publication $publication): array
    {
        $defaultLocale = $this->defaultLocale();
        $snapshot = $this->snapshots->makeGenerationSnapshot($publication, $defaultLocale);

        return array_replace_recursive(
            config('publication-ai.defaults', []),
            [
                'locale' => $defaultLocale,
                'objective' => $snapshot['title'] ?? $publication->title,
                'source_notes' => $snapshot['excerpt'] ?? $publication->excerpt,
            ],
        );
    }

    public function defaultLocale(): string
    {
        return $this->locales->defaultLocale();
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>
     */
    public function editableLocaleDefinitions(): array
    {
        return $this->locales->editableDefinitions()->all();
    }

    /**
     * @return array<string, string>
     */
    public function editableLocaleOptions(): array
    {
        return $this->locales->editableOptions();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function targets(): array
    {
        return config('publication-ai.targets', []);
    }

    /**
     * @return array<string, string>
     */
    public function targetOptions(): array
    {
        $options = [];

        foreach ($this->targets() as $key => $target) {
            $options[$key] = (string) ($target['label'] ?? $key);
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    public function target(string $key): array
    {
        return $this->targets()[$key] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function targetOrFail(string $key): array
    {
        $target = $this->target($key);

        if ($target === []) {
            throw new \RuntimeException(sprintf(
                'AI target [%s] is not configured. Refresh config and restart queue workers.',
                $key !== '' ? $key : '(empty)'
            ));
        }

        return $target;
    }

    public function targetLabel(string $key): string
    {
        return (string) ($this->target($key)['label'] ?? $key);
    }

    public function provider(string $key): string
    {
        return (string) ($this->targetOrFail($key)['provider'] ?? config('ai.default'));
    }

    public function model(string $key): string
    {
        return (string) ($this->targetOrFail($key)['model'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    public function pricing(string $key): array
    {
        return (array) ($this->targetOrFail($key)['pricing'] ?? []);
    }

    public function currency(string $key): string
    {
        return (string) ($this->targetOrFail($key)['currency'] ?? 'USD');
    }

    public function pollSeconds(): int
    {
        return max(2, (int) config('publication-ai.poll_seconds', 5));
    }
}
