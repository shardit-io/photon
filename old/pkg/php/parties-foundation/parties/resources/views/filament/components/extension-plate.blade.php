@php
    $title = $title ?? 'Расширение';
    $statusLabel = $statusLabel ?? 'Недоступно';
    $actionLabel = $actionLabel ?? null;
    $url = $url ?? null;
    $isReady = $isReady ?? false;
    $unavailableLabel = $unavailableLabel ?? 'Недоступно';
    $unavailableHint = $unavailableHint ?? 'Сначала сохрани участника';
    $activeCardClasses = 'w-full rounded-2xl border border-gray-200 bg-white/95 px-5 py-4 shadow-sm transition dark:border-white/10 dark:bg-white/[0.03]';
    $linkCardClasses = $activeCardClasses . ' no-underline hover:border-gray-300 hover:bg-gray-50 dark:hover:border-white/15 dark:hover:bg-white/[0.05]';
    $inactiveCardClasses = 'w-full rounded-2xl border border-dashed border-gray-200 bg-gray-50/80 px-5 py-4 dark:border-white/10 dark:bg-white/[0.02]';
@endphp

<div class="w-full">
    @if ($isReady)
        @if (filled($url))
            <a
                href="{{ $url }}"
                class="block {{ $linkCardClasses }}"
            >
                <div class="text-xs uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ $title }}</div>
                <div class="mt-3 text-3xl font-bold leading-none text-gray-950 dark:text-white">{{ $statusLabel }}</div>

                @if (filled($actionLabel))
                    <div class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $actionLabel }}</div>
                @endif
            </a>
        @else
            <div class="{{ $activeCardClasses }}">
                <div class="text-xs uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ $title }}</div>
                <div class="mt-3 text-3xl font-bold leading-none text-gray-950 dark:text-white">{{ $statusLabel }}</div>

                @if (filled($actionLabel))
                    <div class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $actionLabel }}</div>
                @endif
            </div>
        @endif
    @else
        <div class="{{ $inactiveCardClasses }}">
            <div class="text-xs uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ $title }}</div>
            <div class="mt-3 text-3xl font-bold leading-none text-gray-950 dark:text-white">{{ $unavailableLabel }}</div>
            <div class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $unavailableHint }}</div>
        </div>
    @endif
</div>
