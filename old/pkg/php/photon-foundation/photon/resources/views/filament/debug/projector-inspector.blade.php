<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Projection state</h2>
            @if ($projector === null)
                <p class="mt-2 text-sm text-gray-600">Provide <code>?type=...</code> to inspect a registered rebuild definition.</p>
            @elseif (is_string($projector['error'] ?? null))
                <p class="mt-2 text-sm text-rose-700">{{ $projector['error'] }}</p>
            @else
                <dl class="mt-3 grid gap-2 text-sm text-gray-700">
                    <div>Type: {{ $projector['type'] }}</div>
                    <div>Source target: {{ $projector['source_target'] }}</div>
                    <div>Current live target: {{ $projector['current_live_target'] }}</div>
                    <div>Supported targets: {{ implode(', ', $projector['supported_targets']) }}</div>
                    <div>Snapshot mismatches: {{ $projector['snapshot_mismatch_count'] }}</div>
                </dl>
                @if (is_array($projector['latest_rebuild']))
                    <div class="mt-4 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
                        Latest rebuild {{ $projector['latest_rebuild']['rebuild_operation_id'] }} · {{ $projector['latest_rebuild']['phase'] }}
                        @if (is_int($projector['latest_rebuild']['latest_lag_ms']))
                            · lag {{ $projector['latest_rebuild']['latest_lag_ms'] }} ms
                        @endif
                    </div>
                @endif
            @endif
        </section>

        @if (is_array($projector) && ($projector['replay_targets'] ?? []) !== [])
            <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Replay targets</h2>
                <ul class="mt-2 space-y-2 text-sm text-gray-700">
                    @foreach ($projector['replay_targets'] as $target)
                        <li><a href="{{ $target['replay_url'] }}" class="text-primary-600">{{ $target['target'] }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-filament-panels::page>
