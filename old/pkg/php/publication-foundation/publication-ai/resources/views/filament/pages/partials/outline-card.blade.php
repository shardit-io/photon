@php
    $title = (string) ($section['title'] ?? '');
    $summary = (string) ($section['summary'] ?? '');
    $goal = (string) ($section['goal'] ?? '');
    $targetWords = (int) ($section['target_words'] ?? 0);
    $outlineKey = substr(md5(json_encode([$outlineEditorGenerationId, $index, $title, $summary, $goal, $targetWords])), 0, 12);
@endphp

<article wire:key="outline-section-{{ $outlineKey }}" wire:sort:item="{{ $index }}" class="group overflow-hidden rounded-[24px] border border-zinc-200/80 bg-white/80 shadow-[0_20px_60px_-40px_rgba(15,23,42,0.22)] transition hover:-translate-y-0.5 hover:shadow-[0_26px_70px_-40px_rgba(15,23,42,0.3)] dark:border-white/10 dark:bg-white/[0.035] dark:shadow-[0_20px_60px_-40px_rgba(0,0,0,0.65)]">
    <div class="flex items-center justify-between gap-3 border-b border-zinc-200/80 px-4 py-3 dark:border-white/10">
        <div class="flex items-center gap-3">
            <button type="button" wire:sort:handle class="ai-grab inline-flex h-9 w-9 items-center justify-center rounded-2xl border border-zinc-200/80 bg-zinc-50/80 text-zinc-500 transition hover:border-zinc-300 hover:text-zinc-700 dark:border-white/10 dark:bg-white/[0.04] dark:text-zinc-400 dark:hover:text-white">
                <x-filament::icon icon="heroicon-m-bars-3" class="h-4 w-4" />
            </button>
            <div>
                <div class="text-[11px] font-medium uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-500">Секция {{ $index + 1 }}</div>
                <div class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $targetWords }} слов</div>
            </div>
        </div>
        <div class="rounded-full border border-zinc-200/80 bg-zinc-50/80 px-2.5 py-1 text-[10px] uppercase tracking-[0.16em] text-zinc-500 dark:border-white/10 dark:bg-white/[0.05] dark:text-zinc-500">Plan</div>
    </div>

    <div class="space-y-4 px-4 py-4">
        <label class="block space-y-1.5">
            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Заголовок</span>
            <input wire:model.blur="outlineEditor.sections.{{ $index }}.title" type="text" class="{{ $input }} py-2.5" />
        </label>

        <label class="block space-y-1.5">
            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Summary</span>
            <textarea wire:model.blur="outlineEditor.sections.{{ $index }}.summary" rows="5" class="{{ $input }} resize-y py-2.5"></textarea>
        </label>

        <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_10rem]">
            <label class="block space-y-1.5">
                <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Goal</span>
                <input wire:model.blur="outlineEditor.sections.{{ $index }}.goal" type="text" class="{{ $input }} py-2.5" />
            </label>

            <label class="block space-y-1.5">
                <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Words</span>
                <input wire:model.blur="outlineEditor.sections.{{ $index }}.target_words" type="number" min="120" class="{{ $input }} py-2.5" />
            </label>
        </div>

        <label class="block space-y-1.5">
            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Комментарий для change</span>
            <textarea wire:model="outlineSectionComments.{{ $index }}" rows="3" placeholder="Например: сделать тон спокойнее и убрать воду" class="{{ $input }} resize-y py-2.5"></textarea>
        </label>
    </div>

    <div class="flex items-center justify-between gap-2 border-t border-zinc-200/80 px-4 py-3 dark:border-white/10">
        <div class="text-xs text-zinc-500 dark:text-zinc-500">Targeted rewrite</div>
        <div class="flex gap-2">
            <button type="button" wire:click="regenerateOutlineSection({{ $index }})" wire:target="regenerateOutlineSection({{ $index }})" wire:loading.attr="disabled" class="ai-btn ai-btn-muted ai-btn-sm">
                Перегенерировать
            </button>
            <button type="button" wire:click="changeOutlineSection({{ $index }})" wire:target="changeOutlineSection({{ $index }})" wire:loading.attr="disabled" class="ai-btn ai-btn-primary ai-btn-sm">
                Редактировать
            </button>
        </div>
    </div>
</article>
