<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Dry run</h2>
            @if ($preview === null)
                <p class="mt-2 text-sm text-gray-600">Provide <code>?type=...</code> and <code>&amp;target=...</code> to inspect a rebuild target.</p>
            @elseif (is_string($preview['error'] ?? null))
                <p class="mt-2 text-sm text-rose-700">{{ $preview['error'] }}</p>
            @else
                <dl class="mt-3 grid gap-2 text-sm text-gray-700">
                    <div>Type: {{ $preview['type'] }}</div>
                    <div>Source target: {{ $preview['sourceTarget'] }}</div>
                    <div>Target: {{ $preview['target'] }}</div>
                    <div>Current live target: {{ $preview['currentLiveTarget'] }}</div>
                </dl>
                <div class="mt-4">
                    <x-filament::button wire:click="startReplay">Start replay</x-filament::button>
                </div>
            @endif
        </section>

        @if (is_array($page->startResult))
            <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Replay started</h2>
                <p class="mt-2 text-sm text-gray-700">Operation {{ $page->startResult['operationId'] }} entered phase {{ $page->startResult['phase'] }}.</p>
            </section>
        @endif

        @if (is_string($page->startError) && $page->startError !== '')
            <section class="rounded-xl border border-rose-200 bg-rose-50 p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Replay failed</h2>
                <p class="mt-2 text-sm text-rose-700">{{ $page->startError }}</p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
