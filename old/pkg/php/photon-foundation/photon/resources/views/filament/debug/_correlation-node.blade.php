<li>
    <div>
        <span class="font-medium">{{ $node['event']['event_type'] }}</span>
        <span class="text-gray-600">· {{ $node['event']['event_id'] }}</span>
        @if (($node['is_selected'] ?? false) === true)
            <strong>(selected)</strong>
        @endif
        @if (is_string($node['missing_causation_id'] ?? null) && $node['missing_causation_id'] !== '')
            <span class="text-amber-700">missing parent {{ $node['missing_causation_id'] }}</span>
        @endif
    </div>
    @if (($node['children'] ?? []) !== [])
        <ul class="ml-5 mt-2 space-y-2">
            @foreach ($node['children'] as $child)
                {!! $page->treeHtml([$child])->toHtml() !!}
            @endforeach
        </ul>
    @endif
</li>
