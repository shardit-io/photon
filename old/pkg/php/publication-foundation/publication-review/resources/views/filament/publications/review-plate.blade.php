@php
    /** @var \Init\Publication\Models\Publication|null $publication */

    $title = 'Отзывы';
    $unavailableLabel = 'Недоступно';
    $unavailableHint = 'Сначала сохрани публикацию';
@endphp

<div class="w-full">
    @if ($isReady && filled($url))
        <a
            href="{{ $url }}"
            class="block h-full w-full rounded-2xl border border-zinc-200 bg-white px-5 py-4 no-underline shadow-sm transition hover:border-zinc-300 hover:bg-zinc-50"
        >
            <div class="text-xs uppercase tracking-[0.18em] text-zinc-500">{{ $title }}</div>
            <div class="mt-3 text-3xl font-bold leading-none text-zinc-950">{{ $statusLabel }}</div>
            <div class="mt-3 text-sm text-zinc-600">{{ $actionLabel }}</div>

            @if ($reviewsCount > 0)
                <div class="mt-4 grid gap-3 text-sm md:grid-cols-2">
                    <div class="rounded-xl bg-zinc-50 px-4 py-3">
                        <div class="text-xs uppercase tracking-wide text-zinc-500">Средний рейтинг</div>
                        <div class="mt-1 font-medium text-zinc-950">{{ number_format((float) $averageRating, 2) }}</div>
                    </div>
                    <div class="rounded-xl bg-zinc-50 px-4 py-3">
                        <div class="text-xs uppercase tracking-wide text-zinc-500">Опубликовано отзывов</div>
                        <div class="mt-1 font-medium text-zinc-950">{{ $reviewsCount }}</div>
                    </div>
                </div>
            @endif
        </a>
    @else
        <div class="w-full rounded-2xl border border-zinc-200 bg-zinc-50 px-5 py-4">
            <div class="text-xs uppercase tracking-[0.18em] text-zinc-500">{{ $title }}</div>
            <div class="mt-3 text-3xl font-bold leading-none text-zinc-950">{{ $unavailableLabel }}</div>
            <div class="mt-3 text-sm text-zinc-500">{{ $unavailableHint }}</div>
        </div>
    @endif
</div>
