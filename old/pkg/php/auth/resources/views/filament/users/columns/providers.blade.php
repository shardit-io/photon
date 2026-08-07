@php
    /** @var \Illuminate\Database\Eloquent\Collection<int, \Init\Auth\Models\AuthProvider> $providers */
    $labels = $providers
        ->pluck('provider')
        ->unique()
        ->values();

    $iconMap = [
        'google' => [
            'src' => asset('vendor/auth/providers/google.png'),
            'alt' => 'Google',
            'title' => 'Google',
            'container_style' => 'display:inline-flex;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;border-radius:9999px;background:#ffffff;border:1px solid #d1d5db;',
            'image_style' => 'display:block;width:1rem;height:1rem;object-fit:contain;',
        ],
        'credentials' => [
            'src' => asset('vendor/auth/providers/credentials.svg'),
            'alt' => 'Credentials',
            'title' => 'Credentials',
            'container_style' => 'display:inline-flex;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;border-radius:9999px;background:#f3f4f6;border:1px solid #d1d5db;',
            'image_style' => 'display:block;width:1rem;height:1rem;object-fit:contain;',
        ],
        'github' => [
            'src' => asset('vendor/auth/providers/github.png'),
            'alt' => 'GitHub',
            'title' => 'GitHub',
            'container_style' => 'display:inline-flex;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;border-radius:9999px;background:#ffffff;border:1px solid #d1d5db;',
            'image_style' => 'display:block;width:1rem;height:1rem;object-fit:contain;',
        ],
    ];
@endphp

<div style="display:flex;flex-wrap:wrap;gap:0.375rem;">
    @forelse ($labels as $provider)
        @if (isset($iconMap[$provider]))
            <span title="{{ $iconMap[$provider]['title'] }}" style="{{ $iconMap[$provider]['container_style'] }}">
                <img
                    src="{{ $iconMap[$provider]['src'] }}"
                    alt="{{ $iconMap[$provider]['alt'] }}"
                    style="{{ $iconMap[$provider]['image_style'] }}"
                >
            </span>
        @else
            <span style="display:inline-flex;align-items:center;padding:0.125rem 0.5rem;border-radius:9999px;background:#f3f4f6;border:1px solid #d1d5db;font-size:0.75rem;line-height:1rem;color:#111827;">
                {{ $provider }}
            </span>
        @endif
    @empty
        <span style="color:#6b7280;font-size:0.75rem;line-height:1rem;">-</span>
    @endforelse
</div>
