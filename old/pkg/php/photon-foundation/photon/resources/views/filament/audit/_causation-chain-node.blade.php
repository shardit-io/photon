@php
    /** @var \Init\Photon\Filament\Audit\CausationChainView $view */
    /** @var array{event: \Init\Photon\VersionedState\Audit\AuditEntry, is_selected: bool, missing_causation_id: ?string, children: list<array<string, mixed>>} $node */
    $event = $node['event'];
@endphp

<li class="space-y-2">
    <div @class([
        'rounded-lg border p-3',
        'border-primary-300 bg-primary-50' => $node['is_selected'],
        'border-gray-200 bg-white' => ! $node['is_selected'],
    ])>
        <div class="flex flex-wrap items-center gap-2">
            <p class="font-medium text-gray-950">{{ $event->event_type }}</p>
            @if ($node['is_selected'])
                <span class="rounded-full bg-primary-600 px-2 py-0.5 text-[11px] font-medium text-white">Selected</span>
            @endif
        </div>

        <p class="font-mono text-xs text-gray-600">{{ $event->event_id }}</p>
        <p class="mt-1 text-xs text-gray-500">
            Command {{ $event->command_id ?? 'none' }}
            @if ($event->causation_id !== null)
                · caused by {{ $event->causation_id }}
            @endif
        </p>

        @if ($node['missing_causation_id'] !== null)
            <p class="mt-2 text-xs text-amber-700">
                Parent {{ $node['missing_causation_id'] }} is outside the loaded correlation tree.
            </p>
        @endif
    </div>

    @if ($node['children'] !== [])
        <ul class="ml-5 space-y-3 border-l border-dashed border-gray-300 pl-4">{!! $view->treeHtml($node['children'])->toHtml() !!}</ul>
    @endif
</li>
