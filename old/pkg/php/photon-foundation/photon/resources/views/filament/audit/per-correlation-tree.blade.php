@php
    /** @var array{id:?string,selected:?Init\Photon\VersionedState\Audit\AuditEntry,count:int,roots:list<array<string,mixed>>} $correlation */
    $selected = $correlation['selected'];
@endphp

<x-filament-panels::page>
    <div class="space-y-6 text-sm">
        @if ($correlation['id'] === null)
            <div class="rounded-lg border border-dashed border-gray-300 p-4 text-gray-600">
                Provide a correlation id to inspect a distributed request tree.
            </div>
        @else
            <section class="space-y-2">
                <div>
                    <h3 class="text-base font-semibold text-gray-950">Correlation</h3>
                    <p class="font-mono text-xs text-gray-600">{{ $correlation['id'] }}</p>
                    <p class="text-xs text-gray-500">{{ $correlation['count'] }} event(s) were loaded for this request chain.</p>
                </div>
            </section>

            <section class="space-y-2">
                <h3 class="text-base font-semibold text-gray-950">Focused event</h3>

                @if ($selected instanceof \Init\Photon\VersionedState\Audit\AuditEntry)
                    <div class="rounded-lg border border-gray-200 p-3">
                        <p class="font-medium text-gray-950">{{ $selected->event_type }}</p>
                        <p class="font-mono text-xs text-gray-600">{{ $selected->event_id }}</p>
                        <p class="mt-1 text-xs text-gray-500">
                            Command {{ $selected->command_id ?? 'none' }}
                            @if ($selected->causation_id !== null)
                                · caused by {{ $selected->causation_id }}
                            @endif
                        </p>
                    </div>
                @else
                    <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                        This view is showing the full correlation tree without focusing one event.
                    </div>
                @endif
            </section>

            <section class="space-y-2">
                <h3 class="text-base font-semibold text-gray-950">Correlation tree</h3>

                @if ($correlation['roots'] === [])
                    <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                        No events were loaded for correlation {{ $correlation['id'] }}.
                    </div>
                @else
                    <ul class="space-y-3">{!! \Init\Photon\Filament\Audit\CausationChainView::make([
                        'selected' => $selected,
                        'parent' => null,
                        'parent_missing' => false,
                        'children' => [],
                        'correlation' => [
                            'id' => $correlation['id'],
                            'count' => $correlation['count'],
                            'roots' => $correlation['roots'],
                        ],
                    ])->treeHtml($correlation['roots'])->toHtml() !!}</ul>
                @endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
