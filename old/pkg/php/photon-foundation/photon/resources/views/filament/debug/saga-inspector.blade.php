<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Saga state</h2>
            @if ($saga === null)
                <p class="mt-2 text-sm text-gray-600">Provide <code>?saga_key=...</code> to inspect one persisted saga row.</p>
            @elseif (is_string($saga['error'] ?? null))
                <p class="mt-2 text-sm text-rose-700">{{ $saga['error'] }}</p>
            @else
                <dl class="mt-3 grid gap-2 text-sm text-gray-700">
                    <div>Workflow: {{ class_basename($saga['workflow_class']) }}</div>
                    <div>Status: {{ $saga['status'] }}</div>
                    <div>Aggregate: {{ $saga['aggregate_type'] }} · {{ $saga['aggregate_id'] }} · v{{ $saga['aggregate_version'] }}</div>
                    <div>Retry count: {{ $saga['retry_count'] }}</div>
                    <div>Correlation id: {{ $saga['correlation_id'] ?? 'missing' }}</div>
                </dl>
                @if (is_string($saga['temporal_web_url'] ?? null))
                    <p class="mt-4 text-sm"><a href="{{ $saga['temporal_web_url'] }}" target="_blank" class="text-primary-600">Open in Temporal Web</a></p>
                @else
                    <p class="mt-4 text-sm text-amber-700">Temporal Web is not configured for this environment.</p>
                @endif
            @endif
        </section>
    </div>
</x-filament-panels::page>
