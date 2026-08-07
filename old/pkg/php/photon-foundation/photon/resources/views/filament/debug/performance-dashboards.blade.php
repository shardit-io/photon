<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Budget gate</h2>
            <p class="mt-2 text-sm text-gray-700">Artifact state: {{ $dashboard['artifact']['state'] }} · Gate: {{ $dashboard['gate_status'] }}</p>
            @if (is_string($dashboard['artifact']['path'] ?? null))
                <p class="mt-1 text-sm text-gray-600">Source: {{ $dashboard['artifact']['path'] }}</p>
            @endif
            @if (is_string($dashboard['artifact']['generated_at'] ?? null))
                <p class="mt-1 text-sm text-gray-600">Generated: {{ $dashboard['artifact']['generated_at'] }}</p>
            @endif
        </section>

        @if (($dashboard['entries'] ?? []) !== [])
            <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Observed thresholds</h2>
                <ul class="mt-2 space-y-2 text-sm text-gray-700">
                    @foreach ($dashboard['entries'] as $entry)
                        <li>
                            {{ $entry['metric'] }} · {{ $entry['percentile'] }} · {{ $entry['status'] }}
                            @if (isset($entry['thresholdSeconds']))
                                · threshold {{ $entry['thresholdSeconds'] }}s
                            @endif
                            @if (isset($entry['observedSeconds']) && $entry['observedSeconds'] !== null)
                                · observed {{ $entry['observedSeconds'] }}s
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (($dashboard['scenario_errors'] ?? []) !== [])
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Scenario errors</h2>
                <ul class="mt-2 space-y-2 text-sm text-amber-800">
                    @foreach ($dashboard['scenario_errors'] as $error)
                        <li>{{ $error['id'] ?? 'unknown' }} · {{ $error['message'] ?? 'missing message' }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-filament-panels::page>
