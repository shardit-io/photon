<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Live tail</h2>
            <p class="mt-1 text-sm text-gray-600">
                Filters are passed in the query string as <code>filters[...]</code>. Rows stay in append order and page with opaque cursors.
            </p>
            <div class="mt-4 space-y-3">
                @forelse ($stream['entries'] as $entry)
                    <article class="rounded-lg border border-gray-200 p-3 {{ $entry['is_highlighted'] ? 'bg-amber-50' : 'bg-gray-50' }}">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-mono text-sm">#{{ $entry['append_order'] }}</span>
                            <strong>{{ $entry['event_type'] }}</strong>
                            <span class="text-sm text-gray-600">{{ $entry['aggregate_type'] }} · {{ $entry['aggregate_id'] }} · v{{ $entry['aggregate_version'] }}</span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-4 text-sm">
                            <a href="{{ $entry['highlight_url'] }}" class="text-primary-600">Inspect event</a>
                            @if (is_string($entry['correlation_url'] ?? null))
                                <a href="{{ $entry['correlation_url'] }}" class="text-primary-600">Correlation tree</a>
                            @endif
                            @if (is_string($entry['operation_url'] ?? null))
                                <a href="{{ $entry['operation_url'] }}" class="text-primary-600">Operation status</a>
                            @endif
                            @foreach ($entry['sagas'] as $saga)
                                <a href="{{ $saga['url'] }}" class="text-primary-600">Saga: {{ class_basename($saga['workflow_class']) }}</a>
                            @endforeach
                        </div>
                        @if ($entry['corrects_event_id'])
                            <p class="mt-2 text-sm text-gray-600">Correction lineage starts from event {{ $entry['corrects_event_id'] }}.</p>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600">No events match the current filters.</p>
                @endforelse
            </div>
            @if ($stream['has_more'])
                <div class="mt-4">
                    <a
                        href="{{ $page::url(filters: $page->filters, after: $stream['next_cursor'], highlight_event_id: $page->highlightEventId) }}"
                        class="text-sm font-medium text-primary-600"
                    >
                        Next page
                    </a>
                </div>
            @endif
        </section>

        @if (is_array($highlight))
            <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Selected event</h2>
                <p class="mt-2 text-sm text-gray-700">
                    {{ $highlight['selected']['event_type'] }} · {{ $highlight['selected']['event_id'] }}
                </p>
                @if (is_array($highlight['parent']))
                    <p class="mt-2 text-sm text-gray-600">Parent event: {{ $highlight['parent']['event_id'] }}</p>
                @elseif ($highlight['parent_missing'])
                    <p class="mt-2 text-sm text-amber-700">Parent event is missing from local audit storage.</p>
                @endif
                <div class="mt-4">
                    <h3 class="font-medium">Correction lineage</h3>
                    <ul class="mt-2 space-y-2 text-sm text-gray-700">
                        @foreach ($highlight['correction_lineage'] as $node)
                            <li>
                                @if (($node['kind'] ?? null) === 'gap')
                                    Missing event {{ $node['missing_event_id'] ?? 'unknown' }}
                                @else
                                    {{ $node['event']['event_type'] }} · {{ $node['event']['event_id'] }}
                                    @if (($node['is_selected'] ?? false) === true)
                                        <strong>(selected)</strong>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
