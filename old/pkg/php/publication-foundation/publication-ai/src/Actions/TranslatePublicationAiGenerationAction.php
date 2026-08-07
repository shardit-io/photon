<?php

namespace Init\PublicationAi\Actions;

use Illuminate\Support\Facades\DB;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiLocaleOptions;
use Init\PublicationAi\Support\PublicationAiRichContentBuilder;
use Init\PublicationAi\Support\PublicationAiSourceSnapshotFactory;
use Init\PublicationAi\Support\PublicationAiTranslator;

class TranslatePublicationAiGenerationAction
{
    public function __construct(
        protected PublicationAiConfig $config,
        protected PublicationAiLocaleOptions $locales,
        protected PublicationAiSourceSnapshotFactory $snapshots,
        protected PublicationAiTranslator $translator,
        protected PublicationAiRichContentBuilder $builder,
    ) {
    }

    /**
     * @param array<int, string> $targetLocales
     * @return array<int, string>
     */
    public function handle(
        Publication $publication,
        string $sourceLocale,
        array $targetLocales,
        ?PublicationAiGeneration $generation = null,
        ?string $targetKey = null,
    ): array {
        $editable = collect($this->locales->editableCodes());

        if (! $editable->contains($sourceLocale)) {
            throw new \RuntimeException(sprintf(
                'Source locale [%s] is not editable.',
                $sourceLocale
            ));
        }

        $targetLocales = collect($targetLocales)
            ->map(static fn (mixed $locale): string => trim((string) $locale))
            ->filter()
            ->unique()
            ->reject(static fn (string $locale): bool => $locale === $sourceLocale)
            ->values();

        if ($targetLocales->isEmpty()) {
            throw new \RuntimeException('Choose at least one target locale.');
        }

        $invalidTargets = $targetLocales
            ->reject(fn (string $locale): bool => $editable->contains($locale))
            ->values();

        if ($invalidTargets->isNotEmpty()) {
            throw new \RuntimeException(sprintf(
                'Inactive locales cannot be translated: %s',
                $invalidTargets->implode(', ')
            ));
        }

        $source = $this->snapshots->makeTranslationSource($publication, $sourceLocale, $generation);
        $targetKey = $targetKey !== null && $targetKey !== ''
            ? $targetKey
            : (string) config('publication-ai.defaults.section_target', 'openai:gpt-5.4-mini');

        $translated = $targetLocales
            ->mapWithKeys(function (string $targetLocale) use ($source, $sourceLocale, $targetKey): array {
                $translation = $this->translator->translate(
                    source: $source,
                    sourceLocale: $sourceLocale,
                    targetLocale: $targetLocale,
                    provider: $this->config->provider($targetKey),
                    model: $this->config->model($targetKey),
                );

                return [$targetLocale => $translation];
            })
            ->all();

        DB::transaction(function () use ($publication, $translated): void {
            foreach ($translated as $locale => $translation) {
                $localized = $publication->translateOrNew($locale);
                $localized->title = $translation->title;
                $localized->excerpt = $translation->excerpt;
                $localized->content = $this->builder->buildDocumentFromSections(
                    array_map(static fn ($section): array => $section->toArray(), $translation->sections),
                );
            }

            $publication->save();
        });

        return array_keys($translated);
    }
}
