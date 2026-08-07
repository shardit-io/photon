@php
    $sectionTone = match ($section->status) {
        \Init\PublicationAi\Enums\PublicationAiSectionStatus::GENERATING => [
            'badge' => 'ai-primary-badge',
            'card' => 'ai-primary-ring',
        ],
        \Init\PublicationAi\Enums\PublicationAiSectionStatus::COMPLETED => [
            'badge' => 'border-emerald-200/80 bg-emerald-50/80 text-emerald-700 dark:border-emerald-400/20 dark:bg-emerald-400/10 dark:text-emerald-200',
            'card' => 'border-emerald-200/70 dark:border-emerald-400/20',
        ],
        \Init\PublicationAi\Enums\PublicationAiSectionStatus::FAILED => [
            'badge' => 'border-rose-200/80 bg-rose-50/80 text-rose-700 dark:border-rose-400/20 dark:bg-rose-400/10 dark:text-rose-200',
            'card' => 'border-rose-200/70 dark:border-rose-400/20',
        ],
        default => [
            'badge' => 'border-zinc-200/80 bg-zinc-50/80 text-zinc-700 dark:border-white/10 dark:bg-white/5 dark:text-zinc-300',
            'card' => 'border-zinc-200/70 dark:border-white/10',
        ],
    };
@endphp

<article wire:key="section-{{ $section->id }}" wire:sort:item="{{ $section->id }}" class="overflow-hidden rounded-[26px] border bg-white/90 shadow-[0_20px_60px_-42px_rgba(15,23,42,0.28)] dark:bg-[#12141b]/90 dark:shadow-[0_20px_60px_-42px_rgba(0,0,0,0.7)] {{ $sectionTone['card'] }}">
    <div class="border-b border-zinc-200/80 px-5 py-4 dark:border-white/10 sm:px-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" wire:sort:handle class="ai-grab inline-flex h-9 w-9 items-center justify-center rounded-2xl border border-zinc-200/80 bg-zinc-50/80 text-zinc-500 transition hover:border-zinc-300 hover:text-zinc-700 dark:border-white/10 dark:bg-white/[0.04] dark:text-zinc-400 dark:hover:text-white">
                        <x-filament::icon icon="heroicon-m-bars-3" class="h-4 w-4" />
                    </button>
                    <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Секция {{ $section->position }}</div>
                    <div class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium {{ $sectionTone['badge'] }}">
                        @if ($section->status === \Init\PublicationAi\Enums\PublicationAiSectionStatus::GENERATING)
                            <span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-current animate-pulse"></span>
                        @endif
                        {{ $section->status?->label() }}
                    </div>
                </div>

                <div>
                    <h4 class="text-lg font-semibold leading-tight text-zinc-950 dark:text-white">{{ $section->title }}</h4>
                    @if (filled($section->summary))
                        <p class="mt-2 max-w-4xl text-sm leading-6 text-zinc-600 dark:text-zinc-400">{{ $section->summary }}</p>
                    @endif
                </div>
            </div>

            <div class="grid min-w-[17rem] gap-2 sm:grid-cols-2 lg:w-[18rem]">
                <div class="{{ $soft }} px-3 py-3 text-xs leading-6 text-zinc-500 dark:text-zinc-500">
                    {{ number_format((int) data_get($section->usage, 'prompt_tokens', 0)) }} prompt<br>
                    {{ number_format((int) data_get($section->usage, 'cache_read_input_tokens', 0)) }} cached
                </div>
                <div class="{{ $soft }} px-3 py-3 text-xs leading-6 text-zinc-500 dark:text-zinc-500">
                    {{ number_format((int) data_get($section->usage, 'completion_tokens', 0)) }} output<br>
                    {{ number_format((float) data_get($section->costs, 'estimated_total', 0), 4) }} {{ data_get($section->costs, 'currency', data_get($generation->costs, 'total.currency', 'USD')) }}
                </div>
            </div>
        </div>
    </div>

    <div class="grid gap-0 xl:grid-cols-[minmax(0,1.55fr)_22rem]">
        <div class="px-5 py-5 sm:px-6">
            @if ($section->status === \Init\PublicationAi\Enums\PublicationAiSectionStatus::PENDING)
                <div class="{{ $soft }} px-4 py-4 text-sm text-zinc-500 dark:text-zinc-500">
                    Секция ждет своей очереди на генерацию.
                </div>
            @endif

            @if ($section->status === \Init\PublicationAi\Enums\PublicationAiSectionStatus::GENERATING && ! filled($section->body))
                <div class="ai-primary-badge rounded-2xl px-4 py-4 text-sm">
                    Модель пишет этот раздел прямо сейчас. Поток текста появится здесь автоматически.
                </div>
            @endif

            @if (filled($section->body) || in_array($section->status?->value, [\Init\PublicationAi\Enums\PublicationAiSectionStatus::COMPLETED->value, \Init\PublicationAi\Enums\PublicationAiSectionStatus::FAILED->value], true))
                <div class="space-y-3">
                    <textarea wire:model.blur="sectionBodyEditor.{{ $section->id }}" rows="14" class="block min-h-[24rem] w-full resize-y rounded-[22px] border border-zinc-200/80 bg-zinc-50/75 px-5 py-5 text-[15px] leading-8 text-zinc-700 outline-none transition placeholder:text-zinc-400 dark:border-white/10 dark:bg-black/10 dark:text-zinc-200 dark:placeholder:text-zinc-500"></textarea>
                    <div class="flex justify-end">
                        <button type="button" wire:click="saveSectionBody('{{ $section->id }}')" wire:target="saveSectionBody('{{ $section->id }}')" wire:loading.attr="disabled" class="ai-btn ai-btn-muted ai-btn-sm">
                            Сохранить текст
                        </button>
                    </div>
                </div>
            @endif

            @if (filled($section->error))
                <div class="mt-4 rounded-2xl border border-rose-200/80 bg-rose-50/90 px-4 py-4 text-sm text-rose-700 dark:border-rose-400/20 dark:bg-rose-400/10 dark:text-rose-200">
                    {{ $section->error }}
                </div>
            @endif
        </div>

        <aside class="border-t border-zinc-200/80 bg-zinc-50/60 px-5 py-5 dark:border-white/10 dark:bg-white/[0.025] xl:border-l xl:border-t-0 sm:px-6">
            <div class="space-y-4">
                <div>
                    <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Targeted rewrite</div>
                    <div class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-400">Дай редакторский комментарий и точечно перегенерируй только эту секцию без перезапуска всего материала.</div>
                </div>

                <label class="block space-y-2">
                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Комментарий для change</span>
                    <textarea wire:model="sectionComments.{{ $section->id }}" rows="6" placeholder="Например: сократи вступление, добавь больше конкретики и смягчи тон" class="{{ $input }} resize-y"></textarea>
                </label>

                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-1">
                    <button type="button" wire:click="regenerateSection('{{ $section->id }}')" wire:target="regenerateSection('{{ $section->id }}')" wire:loading.attr="disabled" class="ai-btn ai-btn-muted ai-btn-sm">
                        Перегенерировать
                    </button>
                    <button type="button" wire:click="changeSection('{{ $section->id }}')" wire:target="changeSection('{{ $section->id }}')" wire:loading.attr="disabled" class="ai-btn ai-btn-primary ai-btn-sm">
                        Редактировать
                    </button>
                </div>
            </div>
        </aside>
    </div>
</article>
