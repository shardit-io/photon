<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Correlation</h2>
            @if ($correlation['id'] === null)
                <p class="mt-2 text-sm text-gray-600">No correlation id was provided.</p>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ $correlation['count'] }} local audit event(s) are attached to {{ $correlation['id'] }}.</p>
                <ul class="mt-4 space-y-2 text-sm text-gray-700">{!! $page->treeHtml($correlation['roots'])->toHtml() !!}</ul>
            @endif
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Attached sagas</h2>
            @if ($correlation['sagas'] === [])
                <p class="mt-2 text-sm text-gray-600">No saga start rows were found for this correlation id.</p>
            @else
                <ul class="mt-2 space-y-2 text-sm text-gray-700">
                    @foreach ($correlation['sagas'] as $saga)
                        <li>
                            <a href="{{ $saga['url'] }}" class="text-primary-600">{{ class_basename($saga['workflow_class']) }}</a>
                            · {{ $saga['status'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-filament-panels::page>
