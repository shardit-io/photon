@php
    /** @var \Init\Publication\Models\Publication|null $publication */
    /** @var \Init\PublicationAi\Models\PublicationAiGeneration|null $generation */

    $outlineTitle = \Illuminate\Support\Str::limit((string) \Illuminate\Support\Arr::get($generation?->outline, 'title', $publication?->title), 54);
    $isInteractive = $isReady && filled($url);
    $overlay = '<div class="absolute inset-0" style="background: radial-gradient(circle at top left, color-mix(in srgb, var(--primary-500) 12%, transparent), transparent 35%), radial-gradient(circle at bottom right, rgba(16,185,129,0.12), transparent 35%);"></div>';
@endphp

@component('filament-extensions::components.plate-layout', [
    'href' => $isInteractive ? $url : null,
    'interactive' => $isInteractive,
    'tone' => 'ai',
    'overlay' => $overlay,
])
    <div class="flex h-full flex-col">
        <div class="text-[11px] uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-500">AI workflow</div>
        <div class="mt-3 text-3xl font-semibold leading-none tracking-tight text-zinc-950 dark:text-white">{{ $statusLabel }}</div>
        <div class="mt-3 text-sm leading-6 text-zinc-600 dark:text-zinc-400">{{ $actionLabel }}</div>

        @if ($generation)
            <div class="mt-auto pt-4">
                <div class="grid gap-2 border-t border-zinc-200/80 pt-4 text-xs text-zinc-500 dark:border-white/10 dark:text-zinc-500">
                    <div class="truncate">{{ $outlineTitle }}</div>
                    <div class="flex items-center justify-between gap-2">
                        <span>Секций: {{ $generation->sections->count() }}</span>
                        <span>{{ number_format((float) data_get($generation->costs, 'total.estimated_total', 0), 4) }} {{ data_get($generation->costs, 'total.currency', 'USD') }}</span>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endcomponent
