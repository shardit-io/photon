<?php

namespace Init\PublicationAi\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\PublicationAi\Actions\ApplyPublicationAiGenerationToPublicationAction;
use Init\PublicationAi\Actions\ApprovePublicationAiOutlineAction;
use Init\PublicationAi\Actions\CreatePublicationAiGenerationAction;
use Init\PublicationAi\Actions\DispatchPublicationAiSectionRewriteAction;
use Init\PublicationAi\Actions\DispatchPublicationAiSectionsAction;
use Init\PublicationAi\Actions\GeneratePublicationOutlineAction;
use Init\PublicationAi\Actions\RegeneratePublicationAiOutlineSectionAction;
use Init\PublicationAi\Actions\TranslatePublicationAiGenerationAction;
use Init\PublicationAi\Actions\UpdatePublicationAiOutlineAction;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Models\PublicationAiGenerationSection;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiSourceSnapshotFactory;

class PublicationAiWorkspace extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'publications/{record}/ai';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'publication-ai::filament.pages.publication-ai-workspace';

    public Publication $record;

    public ?array $data = [];

    public string $workspaceTab = 'generation';

    /** @var array{source_locale?: string, target_locales?: array<int, string>} */
    public array $translationData = [];

    public ?string $generationId = null;

    /** @var array<string, mixed> */
    public array $outlineEditor = [];

    /** @var array<int, string> */
    public array $outlineSectionComments = [];

    /** @var array<string, string> */
    public array $sectionComments = [];

    /** @var array<string, string> */
    public array $sectionBodyEditor = [];

    /** @var array<string, string> */
    public array $sectionBodySnapshots = [];

    public ?string $outlineEditorGenerationId = null;

    public ?string $outlineEditorFingerprint = null;

    public function mount(Publication $record): void
    {
        $config = app(PublicationAiConfig::class);

        $this->record = $record;

        abort_unless($this->hasAiTables(), 503, 'Run publication-ai migrations first.');

        $this->generationId = $record->aiGenerations()->latest('created_at')->value('id');

        $this->form->fill(
            $this->generation?->parameters ?? $config->defaultsFor($record),
        );

        $this->syncOutlineEditorState(force: true);
        $this->fillTranslationState();
    }

    public function form(Schema $schema): Schema
    {
        return PublicationAiWorkspaceForm::configure($schema, $this->record);
    }

    public function generateOutline(): void
    {
        $create = app(CreatePublicationAiGenerationAction::class);
        $generate = app(GeneratePublicationOutlineAction::class);
        $this->workspaceTab = 'generation';

        $generation = $generate->handle(
            $create->handle($this->record, $this->form->getState()),
        );

        $this->generationId = $generation->getKey();
        $this->syncOutlineEditorState(force: true);

        Notification::make()
            ->success()
            ->title('Outline сгенерирован')
            ->send();
    }

    public function saveOutlineEdits(bool $notify = true): void
    {
        $update = app(UpdatePublicationAiOutlineAction::class);

        $this->generationId = $update->handle($this->requireGeneration(), $this->outlineEditor)->getKey();
        $this->syncOutlineEditorState(force: true);

        if (! $notify) {
            return;
        }

        Notification::make()
            ->success()
            ->title('Outline обновлен')
            ->send();
    }

    public function reorderOutline(string | int $item, int $position): void
    {
        $sections = array_values((array) data_get($this->outlineEditor, 'sections', []));

        if ($sections === []) {
            return;
        }

        $orderedIndexes = $this->moveItemToPosition(
            array_map(static fn (int $index): string => (string) $index, array_keys($sections)),
            (string) $item,
            $position,
        );

        if ($orderedIndexes === array_map(static fn (int $index): string => (string) $index, array_keys($sections))) {
            return;
        }

        $comments = $this->outlineSectionComments;
        $reorderedSections = [];
        $reorderedComments = [];

        foreach ($orderedIndexes as $newIndex => $oldIndex) {
            $resolvedIndex = (int) $oldIndex;

            $reorderedSections[] = $sections[$resolvedIndex];
            $reorderedComments[$newIndex] = $comments[$resolvedIndex] ?? '';
        }

        data_set($this->outlineEditor, 'sections', array_values($reorderedSections));
        $this->outlineSectionComments = $reorderedComments;

        if ($this->generation?->sections->isNotEmpty()) {
            $currentIds = $this->generation->sections->values()->pluck('id')->all();
            $orderedIds = [];

            foreach ($orderedIndexes as $oldIndex) {
                $resolvedIndex = (int) $oldIndex;

                if (isset($currentIds[$resolvedIndex])) {
                    $orderedIds[] = $currentIds[$resolvedIndex];
                }
            }

            $this->persistSectionPositions($orderedIds);
        }

        $this->saveOutlineEdits(notify: false);
        $this->refreshGeneration();
    }

    public function regenerateOutlineSection(int $index): void
    {
        $regenerate = app(RegeneratePublicationAiOutlineSectionAction::class);

        $this->saveOutlineEdits(notify: false);
        $this->generationId = $regenerate->handle($this->requireGeneration(), $index, 'regenerate')->getKey();
        $this->syncOutlineEditorState(force: true);

        Notification::make()
            ->success()
            ->title('Пункт outline перегенерирован')
            ->send();
    }

    public function changeOutlineSection(int $index): void
    {
        $regenerate = app(RegeneratePublicationAiOutlineSectionAction::class);
        $comment = trim((string) ($this->outlineSectionComments[$index] ?? ''));

        if ($comment === '') {
            Notification::make()
                ->danger()
                ->title('Нужен комментарий для change')
                ->send();

            return;
        }

        $this->saveOutlineEdits(notify: false);
        $this->generationId = $regenerate->handle($this->requireGeneration(), $index, 'change', $comment)->getKey();
        $this->outlineSectionComments[$index] = '';
        $this->syncOutlineEditorState(force: true);

        Notification::make()
            ->success()
            ->title('Пункт outline изменен по комментарию')
            ->send();
    }

    public function approveOutline(): void
    {
        $approve = app(ApprovePublicationAiOutlineAction::class);
        $update = app(UpdatePublicationAiOutlineAction::class);

        if ($this->outlineEditor !== []) {
            $this->generationId = $update->handle($this->requireGeneration(), $this->outlineEditor)->getKey();
        }

        $generation = $this->requireGeneration();
        $this->generationId = $approve->handle($generation)->getKey();
        $this->syncOutlineEditorState(force: true);

        Notification::make()
            ->success()
            ->title('Outline согласован')
            ->send();
    }

    public function generateSections(): void
    {
        $dispatch = app(DispatchPublicationAiSectionsAction::class);
        $generation = $this->requireGeneration();
        $this->generationId = $dispatch->handle($generation)->getKey();

        Notification::make()
            ->success()
            ->title('Секции поставлены в очередь')
            ->body('Генерация идет параллельно по секциям. Страница обновляет статус автоматически.')
            ->send();
    }

    public function reorderSections(string $item, int $position): void
    {
        $generation = $this->requireGeneration();
        $currentSections = $generation->sections->values();
        $currentIds = $currentSections->pluck('id')->all();
        $orderedIds = $this->moveItemToPosition($currentIds, $item, $position);

        if ($orderedIds === array_values($currentIds)) {
            return;
        }

        $this->persistSectionPositions($orderedIds);

        $outlineSections = array_values((array) data_get($this->outlineEditor, 'sections', []));
        $outlineBySectionId = [];
        $outlineCommentsBySectionId = [];

        foreach ($currentSections as $index => $section) {
            $outlineBySectionId[$section->id] = $outlineSections[$index] ?? $this->makeOutlineSectionPayload($section);
            $outlineCommentsBySectionId[$section->id] = $this->outlineSectionComments[$index] ?? '';
        }

        $reorderedOutline = [];
        $reorderedOutlineComments = [];

        foreach ($orderedIds as $newIndex => $sectionId) {
            $section = $currentSections->firstWhere('id', $sectionId);
            $reorderedOutline[] = $outlineBySectionId[$sectionId] ?? ($section ? $this->makeOutlineSectionPayload($section) : []);
            $reorderedOutlineComments[$newIndex] = $outlineCommentsBySectionId[$sectionId] ?? '';
        }

        data_set($this->outlineEditor, 'sections', array_values($reorderedOutline));
        $this->outlineSectionComments = $reorderedOutlineComments;

        $existingSectionComments = $this->sectionComments;
        $this->sectionComments = [];

        foreach ($orderedIds as $sectionId) {
            $this->sectionComments[$sectionId] = $existingSectionComments[$sectionId] ?? '';
        }

        $this->saveOutlineEdits(notify: false);
        $this->refreshGeneration();
    }

    public function regenerateSection(string $sectionId): void
    {
        $dispatch = app(DispatchPublicationAiSectionRewriteAction::class);
        $section = $this->resolveSection($sectionId);
        $dispatch->handle($section, 'regenerate');
        $this->refreshGeneration();

        Notification::make()
            ->success()
            ->title('Секция поставлена на перегенерацию')
            ->send();
    }

    public function changeSection(string $sectionId): void
    {
        $dispatch = app(DispatchPublicationAiSectionRewriteAction::class);
        $comment = trim((string) ($this->sectionComments[$sectionId] ?? ''));

        if ($comment === '') {
            Notification::make()
                ->danger()
                ->title('Нужен комментарий для change')
                ->send();

            return;
        }

        $section = $this->resolveSection($sectionId);
        $dispatch->handle($section, 'change', $comment);
        $this->sectionComments[$sectionId] = '';
        $this->refreshGeneration(force: true);

        Notification::make()
            ->success()
            ->title('Секция поставлена на изменение')
            ->send();
    }

    public function saveSectionBody(string $sectionId): void
    {
        $section = $this->resolveSection($sectionId);
        $body = (string) ($this->sectionBodyEditor[$sectionId] ?? '');

        $section->forceFill([
            'body' => $body,
        ])->save();

        $this->sectionBodyEditor[$sectionId] = $body;
        $this->sectionBodySnapshots[$sectionId] = $body;
        $this->refreshGeneration(force: true);

        Notification::make()
            ->success()
            ->title('Текст секции сохранен')
            ->send();
    }

    public function applyToPublication(): void
    {
        $apply = app(ApplyPublicationAiGenerationToPublicationAction::class);

        $this->generationId = $apply->handle($this->requireGeneration())->getKey();
        $this->record->refresh();
        $this->fillTranslationState(preserveTargets: true);

        Notification::make()
            ->success()
            ->title('Контент применен к публикации')
            ->send();
    }

    public function updatedTranslationDataSourceLocale(string $locale): void
    {
        $targets = array_values(array_filter(
            (array) ($this->translationData['target_locales'] ?? []),
            static fn (string $target): bool => $target !== $locale,
        ));

        $this->translationData['target_locales'] = $targets;
    }

    public function updatedDataLocale(string $locale): void
    {
        $snapshot = app(PublicationAiSourceSnapshotFactory::class)->makeGenerationSnapshot($this->record, $locale);

        if (blank(data_get($this->data, 'objective'))) {
            data_set($this->data, 'objective', $snapshot['title'] ?? null);
        }

        if (blank(data_get($this->data, 'source_notes'))) {
            data_set($this->data, 'source_notes', $snapshot['excerpt'] ?? null);
        }
    }

    public function selectAllTranslationTargets(): void
    {
        $sourceLocale = (string) ($this->translationData['source_locale'] ?? $this->translationSourceLocale());

        $this->translationData['target_locales'] = array_values(array_filter(
            array_column($this->translationLocaleDefinitions, 'code'),
            static fn (string $locale): bool => $locale !== $sourceLocale,
        ));
    }

    public function clearTranslationTargets(): void
    {
        $this->translationData['target_locales'] = [];
    }

    public function translateSelectedLocales(): void
    {
        $translate = app(TranslatePublicationAiGenerationAction::class);
        $sourceLocale = (string) ($this->translationData['source_locale'] ?? '');
        $targetLocales = array_values((array) ($this->translationData['target_locales'] ?? []));

        $translatedLocales = $translate->handle(
            publication: $this->record,
            sourceLocale: $sourceLocale,
            targetLocales: $targetLocales,
            generation: $this->generation,
            targetKey: $this->translationTargetKey(),
        );

        $this->record->refresh();
        $this->fillTranslationState();

        Notification::make()
            ->success()
            ->title('Переводы сохранены')
            ->body(sprintf('Обновлены локали: %s', implode(', ', $translatedLocales)))
            ->send();
    }

    public function refreshGeneration(bool $force = false): void
    {
        if (! $this->hasAiTables()) {
            return;
        }

        if ($this->generationId) {
            $this->generationId = (string) (PublicationAiGeneration::query()->find($this->generationId)?->getKey() ?? $this->generationId);
        }

        $this->record->refresh();
        $this->syncOutlineEditorState(force: $force);
        $this->fillTranslationState(preserveTargets: true);
    }

    public function getGenerationProperty(): ?PublicationAiGeneration
    {
        if (! $this->hasAiTables()) {
            return null;
        }

        if (! $this->generationId) {
            return null;
        }

        return PublicationAiGeneration::query()
            ->with('sections')
            ->find($this->generationId);
    }

    public function getTitle(): string
    {
        return 'AI для публикации';
    }

    public function getHeading(): string
    {
        return 'AI для публикации';
    }

    public function getSubheading(): ?string
    {
        return $this->record->title;
    }

    public function getBreadcrumbs(): array
    {
        return [
            PublicationResource::getUrlForEntity($this->record->entity_code) => PublicationEntityRegistry::label($this->record->entity_code),
            PublicationResource::getUrlForEntity($this->record->entity_code, 'edit', ['record' => $this->record]) => 'Редактирование',
            static::getUrl(['record' => $this->record]) => 'AI',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editPublication')
                ->label('К публикации')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(PublicationResource::getUrlForEntity($this->record->entity_code, 'edit', ['record' => $this->record])),
        ];
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, is_default: bool, sort_order: int}>
     */
    public function getTranslationLocaleDefinitionsProperty(): array
    {
        return app(PublicationAiConfig::class)->editableLocaleDefinitions();
    }

    /**
     * @return array<string, bool>
     */
    public function getTranslationSourceAvailabilityProperty(): array
    {
        $snapshots = app(PublicationAiSourceSnapshotFactory::class);
        $availability = [];

        foreach ($this->translationLocaleDefinitions as $definition) {
            $availability[$definition['code']] = $snapshots->hasTranslationSource(
                publication: $this->record,
                sourceLocale: $definition['code'],
                generation: $this->generation,
            );
        }

        return $availability;
    }

    protected function requireGeneration(): PublicationAiGeneration
    {
        $generation = $this->generation;

        if (! $generation) {
            throw new \RuntimeException('No AI generation found for this publication.');
        }

        return $generation;
    }

    protected function resolveSection(string $sectionId): PublicationAiGenerationSection
    {
        $generation = $this->requireGeneration();
        $section = $generation->sections->firstWhere('id', $sectionId);

        if (! $section) {
            throw new \RuntimeException('Section not found in current generation.');
        }

        return $section;
    }

    protected function syncOutlineEditorState(bool $force = false): void
    {
        $generation = $this->generation;

        if (! $generation) {
            $this->outlineEditor = [];
            $this->outlineEditorGenerationId = null;
            $this->outlineEditorFingerprint = null;
            $this->outlineSectionComments = [];
            $this->sectionComments = [];
            $this->sectionBodyEditor = [];
            $this->sectionBodySnapshots = [];

            return;
        }

        $latestOutline = (array) ($generation->outline ?? []);
        $latestOutlineFingerprint = $this->fingerprintState($latestOutline);
        $currentOutlineFingerprint = $this->fingerprintState($this->outlineEditor);
        $hasUnsavedOutlineChanges = $this->outlineEditor !== []
            && filled($this->outlineEditorFingerprint)
            && $currentOutlineFingerprint !== $this->outlineEditorFingerprint;

        $shouldReplaceOutline = $force
            || $this->outlineEditor === []
            || $this->outlineEditorGenerationId !== (string) $generation->getKey()
            || (! $hasUnsavedOutlineChanges && $latestOutlineFingerprint !== $this->outlineEditorFingerprint);

        if ($shouldReplaceOutline) {
            $this->outlineEditor = $latestOutline;
            $this->outlineEditorFingerprint = $latestOutlineFingerprint;
        }

        $sectionCount = count((array) data_get($this->outlineEditor, 'sections', []));
        $this->outlineSectionComments = array_replace(array_fill(0, $sectionCount, ''), $this->outlineSectionComments);

        $sectionIds = $generation->sections->pluck('id')->all();
        $existingComments = $this->sectionComments;
        $existingBodyEditor = $this->sectionBodyEditor;
        $existingBodySnapshots = $this->sectionBodySnapshots;

        $this->sectionComments = [];
        $this->sectionBodyEditor = [];
        $this->sectionBodySnapshots = [];

        foreach ($generation->sections as $section) {
            $sectionId = (string) $section->id;
            $latestBody = (string) ($section->body ?? '');
            $existingEditor = $existingBodyEditor[$sectionId] ?? null;
            $existingSnapshot = $existingBodySnapshots[$sectionId] ?? null;
            $hasUnsavedBodyChanges = $existingEditor !== null
                && $existingSnapshot !== null
                && $existingEditor !== $existingSnapshot;

            $this->sectionComments[$sectionId] = $existingComments[$sectionId] ?? '';
            $this->sectionBodyEditor[$sectionId] = ($force || $existingEditor === null || (! $hasUnsavedBodyChanges && $latestBody !== $existingSnapshot))
                ? $latestBody
                : $existingEditor;
            $this->sectionBodySnapshots[$sectionId] = $latestBody;
        }

        $this->outlineEditorGenerationId = (string) $generation->getKey();
    }

    protected function fillTranslationState(bool $preserveTargets = false): void
    {
        $editableLocales = array_column($this->translationLocaleDefinitions, 'code');
        $currentSourceLocale = (string) ($this->translationData['source_locale'] ?? '');
        $sourceLocale = $currentSourceLocale !== '' && in_array($currentSourceLocale, $editableLocales, true)
            ? $currentSourceLocale
            : $this->translationSourceLocale();
        $targets = $preserveTargets
            ? array_values(array_filter(
                (array) ($this->translationData['target_locales'] ?? []),
                static fn (string $target): bool => $target !== $sourceLocale,
            ))
            : [];

        $this->translationData = [
            'source_locale' => $sourceLocale,
            'target_locales' => $targets,
        ];
    }

    protected function hasAiTables(): bool
    {
        return DatabaseSchema::hasTable('publication_ai_generations')
            && DatabaseSchema::hasTable('publication_ai_generation_sections');
    }

    protected function fingerprintState(mixed $state): string
    {
        return md5(json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'null');
    }

    /**
     * @param  array<int, int|string>  $items
     * @return array<int, int|string>
     */
    protected function moveItemToPosition(array $items, string $targetItem, int $position): array
    {
        $items = array_values($items);
        $currentIndex = null;

        foreach ($items as $index => $item) {
            if ((string) $item === $targetItem) {
                $currentIndex = $index;
                break;
            }
        }

        if ($currentIndex === null) {
            return $items;
        }

        $position = max(0, min($position, count($items) - 1));

        if ($currentIndex === $position) {
            return $items;
        }

        $item = $items[$currentIndex];
        array_splice($items, $currentIndex, 1);
        array_splice($items, $position, 0, [$item]);

        return array_values($items);
    }

    /**
     * @param  array<int, string>  $orderedIds
     */
    protected function persistSectionPositions(array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $index => $sectionId) {
            PublicationAiGenerationSection::query()
                ->whereKey($sectionId)
                ->update(['position' => $index + 1]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function makeOutlineSectionPayload(PublicationAiGenerationSection $section): array
    {
        return [
            'title' => $section->title,
            'summary' => $section->summary,
            'goal' => $section->goal,
            'target_words' => $section->target_words,
        ];
    }

    protected function translationSourceLocale(): string
    {
        $generationLocale = $this->generation
            ? (string) data_get($this->generation->parameters, 'locale', '')
            : '';

        if ($generationLocale !== '') {
            return $generationLocale;
        }

        $formLocale = (string) data_get($this->data, 'locale', '');

        if ($formLocale !== '') {
            return $formLocale;
        }

        return app(PublicationAiConfig::class)->defaultLocale();
    }

    protected function translationTargetKey(): string
    {
        return (string) (data_get($this->data, 'section_target')
            ?: data_get($this->generation?->parameters ?? [], 'section_target')
            ?: config('publication-ai.defaults.section_target', 'openai:gpt-5.4-mini'));
    }
}
