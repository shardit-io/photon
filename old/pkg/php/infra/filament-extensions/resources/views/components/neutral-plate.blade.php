@props([
    'title' => 'Расширение',
    'statusLabel' => 'Недоступно',
    'actionLabel' => null,
    'href' => null,
    'isReady' => false,
    'unavailableLabel' => 'Недоступно',
    'unavailableHint' => 'Сначала сохрани запись',
])

@php
    $isInteractive = (bool) $isReady && filled($href);
@endphp

@component('filament-extensions::components.plate-layout', [
    'href' => $isInteractive ? $href : null,
    'interactive' => $isInteractive,
    'tone' => 'neutral',
])
    <div class="text-xs uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ $title }}</div>

    @if ($isReady)
        <div class="mt-3 text-3xl font-bold leading-none text-gray-950 dark:text-white">{{ $statusLabel }}</div>

        @if (filled($actionLabel))
            <div class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $actionLabel }}</div>
        @endif
    @else
        <div class="mt-3 text-3xl font-bold leading-none text-gray-950 dark:text-white">{{ $unavailableLabel }}</div>
        <div class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $unavailableHint }}</div>
    @endif
@endcomponent
