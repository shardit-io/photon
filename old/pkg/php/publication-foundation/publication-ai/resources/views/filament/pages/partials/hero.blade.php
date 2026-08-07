<div class="ai-hero px-5 py-5 sm:px-7 sm:py-6">
    <div class="flex flex-col gap-6 xl:flex-row xl:items-start xl:justify-between">
        <div class="max-w-3xl space-y-3">
            <div class="inline-flex items-center rounded-full border border-zinc-200/80 bg-white/80 px-3 py-1 text-[11px] font-medium uppercase tracking-[0.22em] text-zinc-500 dark:border-white/10 dark:bg-white/[0.05] dark:text-zinc-500">
                Publication AI Workspace
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-2xl font-semibold tracking-tight text-zinc-950 dark:text-white sm:text-3xl">
                    {{ $generation?->status?->label() ?? 'Подготовь бриф и собери outline' }}
                </h2>

                @if ($generation)
                    <div class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium {{ $generationStatusClasses }}">
                        {{ $generation->status?->label() }}
                    </div>
                @endif
            </div>

            <p class="max-w-2xl text-sm leading-6 text-zinc-600 dark:text-zinc-400">
                @if ($generation)
                    {{ $completedSections }} из {{ $totalSections }} секций готовы.
                    @if ($generatingSections > 0)
                        {{ $generatingSections }} сейчас генерируются.
                    @endif
                    @if ($pendingSections > 0)
                        {{ $pendingSections }} ждут очереди.
                    @endif
                    @if ($failedSections > 0)
                        {{ $failedSections }} требуют внимания.
                    @endif
                @else
                    Сначала сформируй outline, затем поправь его вручную или через targeted regenerate/change, и только потом запускай параллельную генерацию секций.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2 xl:max-w-[32rem] xl:justify-end">
            <button type="button" wire:click="generateOutline" wire:target="generateOutline" wire:loading.attr="disabled" class="ai-btn ai-btn-primary">
                <span wire:loading.remove wire:target="generateOutline">Сгенерировать outline</span>
                <span wire:loading.inline-flex wire:target="generateOutline" class="items-center gap-2">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity="0.25" stroke-width="4"></circle>
                        <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
                    </svg>
                    Генерируется...
                </span>
            </button>

            @if ($generation)
                <button type="button" wire:click="saveOutlineEdits" wire:target="saveOutlineEdits" wire:loading.attr="disabled" class="ai-btn ai-btn-muted">
                    Сохранить outline
                </button>
            @endif

            @if ($canApproveOutline)
                <button type="button" wire:click="approveOutline" wire:target="approveOutline" wire:loading.attr="disabled" class="ai-btn ai-btn-warning">
                    Согласовать outline
                </button>
            @endif

            @if ($canGenerateSections)
                <button type="button" wire:click="generateSections" wire:target="generateSections" wire:loading.attr="disabled" class="ai-btn ai-btn-primary">
                    Сгенерировать секции
                </button>
            @endif

            @if ($canApply)
                <button type="button" wire:click="applyToPublication" wire:target="applyToPublication" wire:loading.attr="disabled" class="ai-btn ai-btn-success">
                    Применить в публикацию
                </button>
            @endif
        </div>
    </div>

    @if ($generation)
        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="{{ $soft }} ai-primary-ring px-4 py-4">
                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Прогресс</div>
                <div class="mt-2 flex items-end justify-between gap-3">
                    <div class="text-3xl font-semibold leading-none text-zinc-950 dark:text-white">{{ $progressPercent }}%</div>
                    <div class="text-xs text-zinc-500 dark:text-zinc-500">{{ $completedSections }}/{{ max($totalSections, 1) }}</div>
                </div>
                <div class="ai-progress-track mt-4 h-2 overflow-hidden rounded-full">
                    <div class="ai-progress-fill h-full rounded-full transition-all" style="width: {{ $progressPercent }}%"></div>
                </div>
            </div>

            <div class="{{ $soft }} px-4 py-4">
                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Input</div>
                <div class="mt-2 text-3xl font-semibold leading-none text-zinc-950 dark:text-white">{{ number_format((int) data_get($generation->usage, 'total.prompt_tokens', 0)) }}</div>
            </div>

            <div class="{{ $soft }} px-4 py-4">
                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Cached</div>
                <div class="mt-2 text-3xl font-semibold leading-none text-zinc-950 dark:text-white">{{ number_format((int) data_get($generation->usage, 'total.cache_read_input_tokens', 0)) }}</div>
            </div>

            <div class="{{ $soft }} px-4 py-4">
                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Output</div>
                <div class="mt-2 text-3xl font-semibold leading-none text-zinc-950 dark:text-white">{{ number_format((int) data_get($generation->usage, 'total.completion_tokens', 0)) }}</div>
            </div>

            <div class="{{ $soft }} px-4 py-4">
                <div class="text-[11px] uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Стоимость</div>
                <div class="mt-2 text-3xl font-semibold leading-none text-zinc-950 dark:text-white">{{ number_format((float) data_get($generation->costs, 'total.estimated_total', 0), 4) }}</div>
                <div class="mt-2 text-xs uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">{{ data_get($generation->costs, 'total.currency', 'USD') }}</div>
            </div>
        </div>
    @endif
</div>
