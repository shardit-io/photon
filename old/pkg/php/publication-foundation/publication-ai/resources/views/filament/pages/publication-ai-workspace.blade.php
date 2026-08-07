@php
    /** @var \Init\PublicationAi\Filament\Pages\PublicationAiWorkspace $this */

    use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
    use Init\PublicationAi\Enums\PublicationAiSectionStatus;

    $generation = $this->generation;
    $sections = $generation?->sections ?? collect();
    $outlineSections = array_values((array) data_get($this->outlineEditor, 'sections', []));
    $outlineTitle = (string) data_get($this->outlineEditor, 'title', '');
    $outlineExcerpt = (string) data_get($this->outlineEditor, 'excerpt', '');
    $translationLocaleDefinitions = $this->translationLocaleDefinitions;
    $translationSourceAvailability = $this->translationSourceAvailability;
    $translationSourceLocale = (string) data_get($this->translationData, 'source_locale', '');
    $selectedTargetLocales = array_values((array) data_get($this->translationData, 'target_locales', []));
    $translationSourceDefinition = collect($translationLocaleDefinitions)->firstWhere('code', $translationSourceLocale);
    $canTranslateFromSource = (bool) ($translationSourceAvailability[$translationSourceLocale] ?? false);
    $hasMultipleEditableLocales = count($translationLocaleDefinitions) > 1;

    $completedSections = $sections->filter(fn ($section) => $section->status === PublicationAiSectionStatus::COMPLETED)->count();
    $generatingSections = $sections->filter(fn ($section) => $section->status === PublicationAiSectionStatus::GENERATING)->count();
    $pendingSections = $sections->filter(fn ($section) => $section->status === PublicationAiSectionStatus::PENDING)->count();
    $failedSections = $sections->filter(fn ($section) => $section->status === PublicationAiSectionStatus::FAILED)->count();
    $totalSections = $sections->count();
    $progressPercent = $totalSections > 0 ? (int) round(($completedSections / $totalSections) * 100) : 0;

    $generationStatusClasses = match ($generation?->status) {
        PublicationAiGenerationStatus::OUTLINE_PENDING_APPROVAL => 'border-amber-200/80 bg-amber-50/80 text-amber-700 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-200',
        PublicationAiGenerationStatus::OUTLINE_APPROVED,
        PublicationAiGenerationStatus::SECTIONS_QUEUED,
        PublicationAiGenerationStatus::GENERATING_SECTIONS => 'ai-primary-badge',
        PublicationAiGenerationStatus::COMPLETED => 'border-emerald-200/80 bg-emerald-50/80 text-emerald-700 dark:border-emerald-400/20 dark:bg-emerald-400/10 dark:text-emerald-200',
        PublicationAiGenerationStatus::FAILED => 'border-rose-200/80 bg-rose-50/80 text-rose-700 dark:border-rose-400/20 dark:bg-rose-400/10 dark:text-rose-200',
        default => 'border-zinc-200/80 bg-zinc-50/80 text-zinc-700 dark:border-white/10 dark:bg-white/5 dark:text-zinc-300',
    };

    $canApproveOutline = $generation && $generation->status === PublicationAiGenerationStatus::OUTLINE_PENDING_APPROVAL;
    $canGenerateSections = $generation && in_array($generation->status?->value, [
        PublicationAiGenerationStatus::OUTLINE_APPROVED->value,
        PublicationAiGenerationStatus::SECTIONS_QUEUED->value,
        PublicationAiGenerationStatus::GENERATING_SECTIONS->value,
        PublicationAiGenerationStatus::FAILED->value,
    ], true);
    $canApply = $generation && $generation->status === PublicationAiGenerationStatus::COMPLETED;

    $shell = 'rounded-[28px] border border-zinc-200/80 bg-white/90 shadow-[0_24px_80px_-40px_rgba(15,23,42,0.28)] backdrop-blur dark:border-white/10 dark:bg-[#111218]/90 dark:shadow-[0_24px_80px_-40px_rgba(0,0,0,0.7)]';
    $soft = 'rounded-[22px] border border-zinc-200/70 bg-zinc-50/80 dark:border-white/10 dark:bg-white/[0.04]';
    $input = 'ai-input block w-full rounded-2xl border border-zinc-200 bg-white/90 px-4 py-3 text-sm text-zinc-950 shadow-sm outline-none transition placeholder:text-zinc-400 dark:border-white/10 dark:bg-white/[0.04] dark:text-white dark:placeholder:text-zinc-500';
@endphp

<x-filament-panels::page>
    @include('publication-ai::filament.pages.partials.styles')

    <div wire:poll.{{ app(\Init\PublicationAi\Support\PublicationAiConfig::class)->pollSeconds() }}s="refreshGeneration" class="publication-ai-workspace mx-auto max-w-[1560px] space-y-6">
        <nav class="flex flex-wrap gap-2">
            <button
                type="button"
                wire:click="$set('workspaceTab', 'generation')"
                @class([
                    'ai-btn ai-btn-sm',
                    'ai-btn-primary' => $this->workspaceTab === 'generation',
                    'ai-btn-muted' => $this->workspaceTab !== 'generation',
                ])
            >
                Генерация
            </button>

            <button
                type="button"
                wire:click="$set('workspaceTab', 'translations')"
                @class([
                    'ai-btn ai-btn-sm',
                    'ai-btn-primary' => $this->workspaceTab === 'translations',
                    'ai-btn-muted' => $this->workspaceTab !== 'translations',
                ])
            >
                Переводы
            </button>
        </nav>

        <section class="{{ $shell }} overflow-hidden">
            @include('publication-ai::filament.pages.partials.hero', [
                'generation' => $generation,
                'generationStatusClasses' => $generationStatusClasses,
                'completedSections' => $completedSections,
                'generatingSections' => $generatingSections,
                'pendingSections' => $pendingSections,
                'failedSections' => $failedSections,
                'totalSections' => $totalSections,
                'progressPercent' => $progressPercent,
                'canApproveOutline' => $canApproveOutline,
                'canGenerateSections' => $canGenerateSections,
                'canApply' => $canApply,
                'soft' => $soft,
            ])
        </section>

        @if ($this->workspaceTab === 'generation')
            <section class="{{ $shell }} px-5 py-5 sm:px-7 sm:py-6">
                <div class="mb-5 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Brief</div>
                        <h3 class="mt-2 text-lg font-semibold text-zinc-950 dark:text-white">Параметры генерации</h3>
                    </div>
                    <div class="text-sm text-zinc-500 dark:text-zinc-500">Компактный бриф, который управляет и outline, и секциями.</div>
                </div>

                <div class="rounded-[24px] border border-zinc-200/70 bg-zinc-50/70 px-4 py-4 dark:border-white/10 dark:bg-white/[0.025]">
                    {{ $this->form }}
                </div>
            </section>

            @if ($generation)
                <section class="{{ $shell }} px-5 py-5 sm:px-7 sm:py-6">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Outline</div>
                            <h3 class="mt-2 text-lg font-semibold text-zinc-950 dark:text-white">План генерации</h3>
                        </div>
                        <div class="flex items-center gap-3 text-sm text-zinc-500 dark:text-zinc-500">
                            <span>Порядок секций и плана синхронизирован.</span>
                            <span class="inline-flex items-center gap-2 rounded-full border border-zinc-200/80 px-3 py-1 dark:border-white/10">
                                <x-filament::icon icon="heroicon-m-bars-3" class="h-4 w-4" />
                                Перетащи карточку
                            </span>
                        </div>
                    </div>

                    <div class="mt-6 space-y-4">
                        <div class="grid gap-4">
                            <div class="{{ $soft }} p-4">
                                <label class="block space-y-2">
                                    <span class="text-xs font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Заголовок outline</span>
                                    <input wire:model.blur="outlineEditor.title" type="text" class="{{ $input }}" />
                                </label>
                            </div>

                            <div class="{{ $soft }} p-4">
                                <label class="block space-y-2">
                                    <span class="text-xs font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Excerpt</span>
                                    <textarea wire:model.blur="outlineEditor.excerpt" rows="4" class="{{ $input }} resize-y"></textarea>
                                </label>
                            </div>
                        </div>

                        <div wire:sort="reorderOutline" class="grid gap-4 xl:grid-cols-2">
                            @foreach ($outlineSections as $index => $section)
                                @include('publication-ai::filament.pages.partials.outline-card', [
                                    'section' => $section,
                                    'index' => $index,
                                    'outlineEditorGenerationId' => $this->outlineEditorGenerationId,
                                    'outlineSectionComments' => $this->outlineSectionComments,
                                    'input' => $input,
                                ])
                            @endforeach
                        </div>
                    </div>
                </section>

                @if ($generation->sections->isNotEmpty())
                    <section class="{{ $shell }} px-5 py-5 sm:px-7 sm:py-6">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                            <div>
                                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Sections</div>
                                <h3 class="mt-2 text-lg font-semibold text-zinc-950 dark:text-white">Параллельная генерация по разделам</h3>
                            </div>
                            <div class="flex items-center gap-3 text-sm text-zinc-500 dark:text-zinc-500">
                                <span>Любую секцию можно перетащить, перегенерировать или изменить по комментарию.</span>
                            </div>
                        </div>

                        <div wire:sort="reorderSections" class="mt-6 space-y-5">
                            @foreach ($generation->sections as $section)
                                @include('publication-ai::filament.pages.partials.section-card', [
                                    'section' => $section,
                                    'generation' => $generation,
                                    'sectionComments' => $this->sectionComments,
                                    'sectionBodyEditor' => $this->sectionBodyEditor,
                                    'soft' => $soft,
                                    'input' => $input,
                                ])
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif
        @else
            <section class="{{ $shell }} px-5 py-5 sm:px-7 sm:py-6">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Translations</div>
                        <h3 class="mt-2 text-lg font-semibold text-zinc-950 dark:text-white">Переводы публикации</h3>
                    </div>
                    <div class="max-w-2xl text-sm text-zinc-500 dark:text-zinc-500">
                        Выбери root locale, затем переведи материал в любые editable locale. Draft locale доступны в админке, inactive сюда не попадают.
                    </div>
                </div>

                @if (! $hasMultipleEditableLocales)
                    <div class="mt-6 rounded-[22px] border border-zinc-200/70 bg-zinc-50/80 px-4 py-4 text-sm text-zinc-600 dark:border-white/10 dark:bg-white/[0.04] dark:text-zinc-300">
                        Для переводов нужна хотя бы одна дополнительная editable locale.
                    </div>
                @else
                    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)]">
                        <div class="{{ $soft }} p-4">
                            <div class="grid gap-4">
                                <label class="block space-y-2">
                                    <span class="text-xs font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Root locale</span>
                                    <select wire:model.live="translationData.source_locale" class="{{ $input }}">
                                        @foreach ($translationLocaleDefinitions as $definition)
                                            <option value="{{ $definition['code'] }}">{{ $definition['label'] }}{{ $definition['status'] === 'draft' ? ' · draft' : '' }}</option>
                                        @endforeach
                                    </select>
                                </label>

                                <div class="rounded-[20px] border border-zinc-200/70 bg-white/70 px-4 py-4 dark:border-white/10 dark:bg-white/[0.03]">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <div class="text-xs font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Статус источника</div>
                                            <div class="mt-2 text-sm font-medium text-zinc-950 dark:text-white">
                                                {{ $translationSourceDefinition['label'] ?? strtoupper($translationSourceLocale) }}
                                            </div>
                                        </div>
                                        <div class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium {{ $canTranslateFromSource ? 'border-emerald-200/80 bg-emerald-50/80 text-emerald-700 dark:border-emerald-400/20 dark:bg-emerald-400/10 dark:text-emerald-200' : 'border-amber-200/80 bg-amber-50/80 text-amber-700 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-200' }}">
                                            {{ $canTranslateFromSource ? 'Есть источник для перевода' : 'Сначала нужен контент в root locale' }}
                                        </div>
                                    </div>

                                    <p class="mt-3 text-sm leading-6 text-zinc-500 dark:text-zinc-400">
                                        @if ($canTranslateFromSource)
                                            Если для выбранной locale есть completed generation, будет использован именно он. Иначе перевод пойдет из текущего локализованного контента публикации.
                                        @else
                                            Сгенерируй и/или примени контент для этой locale, либо выбери другую locale с уже готовым материалом.
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap gap-2">
                                    <button type="button" wire:click="selectAllTranslationTargets" class="ai-btn ai-btn-muted ai-btn-sm">
                                        Выбрать все target locale
                                    </button>
                                    <button type="button" wire:click="clearTranslationTargets" class="ai-btn ai-btn-muted ai-btn-sm">
                                        Очистить выбор
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    wire:click="translateSelectedLocales"
                                    wire:target="translateSelectedLocales"
                                    wire:loading.attr="disabled"
                                    @disabled(! $canTranslateFromSource || $selectedTargetLocales === [])
                                    class="ai-btn ai-btn-primary"
                                >
                                    <span wire:loading.remove wire:target="translateSelectedLocales">Перевести выбранные locale</span>
                                    <span wire:loading.inline-flex wire:target="translateSelectedLocales" class="items-center gap-2">
                                        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity="0.25" stroke-width="4"></circle>
                                            <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                                        </svg>
                                        Переводим...
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div class="{{ $soft }} p-4">
                            <div class="mb-4 flex items-center justify-between gap-3">
                                <div>
                                    <div class="text-xs font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Target locale</div>
                                    <div class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Inactive locale скрыты. Draft locale можно переводить и держать внутри админки до активации.</div>
                                </div>
                                <div class="text-sm font-medium text-zinc-950 dark:text-white">{{ count($selectedTargetLocales) }} выбрано</div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($translationLocaleDefinitions as $definition)
                                    @php
                                        $code = $definition['code'];
                                        $isSource = $code === $translationSourceLocale;
                                        $statusBadge = match ($definition['status']) {
                                            'draft' => 'border-amber-200/80 bg-amber-50/80 text-amber-700 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-200',
                                            default => 'border-zinc-200/80 bg-zinc-50/80 text-zinc-700 dark:border-white/10 dark:bg-white/[0.04] dark:text-zinc-300',
                                        };
                                    @endphp

                                    <label class="rounded-[20px] border border-zinc-200/70 bg-white/80 px-4 py-4 transition hover:border-zinc-300 dark:border-white/10 dark:bg-white/[0.03]">
                                        <div class="flex items-start gap-3">
                                            <input
                                                type="checkbox"
                                                value="{{ $code }}"
                                                wire:model.live="translationData.target_locales"
                                                @disabled($isSource)
                                                class="mt-1 rounded border-zinc-300 text-primary-600 shadow-sm focus:ring-primary-500 dark:border-white/15 dark:bg-white/5"
                                            />

                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <div class="text-sm font-medium text-zinc-950 dark:text-white">{{ $definition['label'] }}</div>
                                                    <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $statusBadge }}">
                                                        {{ $definition['status'] }}
                                                    </span>
                                                    @if ($definition['is_default'])
                                                        <span class="inline-flex items-center rounded-full border border-primary-200/80 bg-primary-50/80 px-2 py-0.5 text-[11px] font-medium text-primary-700 dark:border-primary-400/20 dark:bg-primary-400/10 dark:text-primary-200">
                                                            default
                                                        </span>
                                                    @endif
                                                </div>

                                                <div class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                                                    @if ($isSource)
                                                        Эта locale выбрана как root locale.
                                                    @elseif (($translationSourceAvailability[$code] ?? false) === true)
                                                        В этой locale уже есть свой источник, но можно и перезаписать переводом.
                                                    @else
                                                        Контент будет создан или обновлен переводом из root locale.
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
