@props([
    'href' => null,
    'interactive' => false,
    'tone' => 'neutral',
    'overlay' => null,
    'contentClass' => '',
])

@php
    $isInteractive = (bool) $interactive && filled($href);

    $toneClasses = match ($tone) {
        'neutral' => $isInteractive
            ? 'border-gray-200 bg-white/95 shadow-sm hover:-translate-y-0.5 hover:border-gray-300 hover:bg-gray-50 dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-white/15 dark:hover:bg-white/[0.05]'
            : 'border-dashed border-gray-200 bg-gray-50/80 dark:border-white/10 dark:bg-white/[0.02]',
        'ai' => $isInteractive
            ? 'border-zinc-200/80 bg-white/95 shadow-[0_18px_44px_-34px_rgba(15,23,42,0.28)] hover:-translate-y-0.5 hover:border-zinc-300 hover:shadow-[0_24px_56px_-32px_rgba(15,23,42,0.32)] dark:border-white/10 dark:bg-[#12141b]/90 dark:shadow-[0_18px_44px_-34px_rgba(0,0,0,0.65)] dark:hover:border-white/15 dark:hover:shadow-[0_24px_56px_-32px_rgba(0,0,0,0.75)]'
            : 'border-zinc-200/80 bg-zinc-50/80 dark:border-white/10 dark:bg-white/[0.03]',
        default => $isInteractive
            ? 'border-gray-200 bg-white/95 shadow-sm hover:-translate-y-0.5 hover:border-gray-300 hover:bg-gray-50 dark:border-white/10 dark:bg-white/[0.03] dark:hover:border-white/15 dark:hover:bg-white/[0.05]'
            : 'border-dashed border-gray-200 bg-gray-50/80 dark:border-white/10 dark:bg-white/[0.02]',
    };

    $tag = $isInteractive ? 'a' : 'div';
@endphp

<div {{ $attributes->class(['h-full w-full']) }}>
    <{{ $tag }}
        @class([
            'group relative block h-full min-h-48 overflow-hidden rounded-2xl border px-5 py-4 transition duration-200',
            'no-underline' => $isInteractive,
            $toneClasses,
        ])
        @if ($isInteractive)
            href="{{ $href }}"
        @endif
    >
        @if (filled($overlay))
            <div class="pointer-events-none absolute inset-0 opacity-70">
                {!! $overlay !!}
            </div>
        @endif

        <div @class(['relative flex h-full flex-col', $contentClass])>
            {{ $slot }}
        </div>
    </{{ $tag }}>
</div>
