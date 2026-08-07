@php
    /** @var \Init\Photon\Filament\Audit\CausationChainView $view */
    /** @var array{selected: \Init\Photon\VersionedState\Audit\AuditEntry, parent: ?\Init\Photon\VersionedState\Audit\AuditEntry, parent_missing: bool, children: list<\Init\Photon\VersionedState\Audit\AuditEntry>, correlation: array{id: ?string, count: int, roots: list<array<string, mixed>>}} $inspection */
    $selected = $inspection['selected'];
@endphp

<div class="space-y-6 text-sm">
    <section class="space-y-2">
        <div>
            <h3 class="text-base font-semibold text-gray-950">Selected event</h3>
            <p class="text-gray-600">Photon shows causation lineage separately from aggregate parentage.</p>
        </div>

        <dl class="grid gap-3 md:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">Event</dt>
                <dd class="text-gray-950">{{ $selected->event_type }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">Event ID</dt>
                <dd class="font-mono text-xs text-gray-700">{{ $selected->event_id }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">Command ID</dt>
                <dd class="font-mono text-xs text-gray-700">{{ $selected->command_id ?? 'No command id recorded' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">Causation ID</dt>
                <dd class="font-mono text-xs text-gray-700">{{ $selected->causation_id ?? 'No causation parent' }}</dd>
            </div>
            <div class="md:col-span-2">
                <dt class="text-xs font-medium uppercase tracking-wide text-gray-500">Correlation ID</dt>
                <dd class="font-mono text-xs text-gray-700">{{ $selected->correlation_id ?? 'No correlation id recorded' }}</dd>
            </div>
        </dl>
    </section>

    <section class="space-y-2">
        <h3 class="text-base font-semibold text-gray-950">Direct parent</h3>

        @if ($inspection['parent'] instanceof \Init\Photon\VersionedState\Audit\AuditEntry)
            <div class="rounded-lg border border-gray-200 p-3">
                <p class="font-medium text-gray-950">{{ $inspection['parent']->event_type }}</p>
                <p class="font-mono text-xs text-gray-600">{{ $inspection['parent']->event_id }}</p>
                <p class="mt-1 text-xs text-gray-500">Command {{ $inspection['parent']->command_id ?? 'none' }}</p>
            </div>
        @elseif ($inspection['parent_missing'])
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900">
                Causation parent {{ $selected->causation_id }} is not available in the event log.
            </div>
        @else
            <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                This event started a causation chain.
            </div>
        @endif
    </section>

    <section class="space-y-2">
        <h3 class="text-base font-semibold text-gray-950">Direct children</h3>

        @if ($inspection['children'] === [])
            <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                No child events currently reference this event through <code>causation_id</code>.
            </div>
        @else
            <ul class="space-y-2">
                @foreach ($inspection['children'] as $child)
                    <li class="rounded-lg border border-gray-200 p-3">
                        <p class="font-medium text-gray-950">{{ $child->event_type }}</p>
                        <p class="font-mono text-xs text-gray-600">{{ $child->event_id }}</p>
                        <p class="mt-1 text-xs text-gray-500">Command {{ $child->command_id ?? 'none' }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-2">
        <h3 class="text-base font-semibold text-gray-950">Correlation tree</h3>

        @if ($inspection['correlation']['id'] === null)
            <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                This event has no <code>correlation_id</code>, so Photon cannot assemble a full request tree.
            </div>
        @elseif ($inspection['correlation']['roots'] === [])
            <div class="rounded-lg border border-dashed border-gray-300 p-3 text-gray-600">
                No events were loaded for correlation {{ $inspection['correlation']['id'] }}.
            </div>
        @else
            <p class="text-xs text-gray-500">
                {{ $inspection['correlation']['count'] }} event(s) share correlation {{ $inspection['correlation']['id'] }}.
            </p>

            <ul class="space-y-3">{!! $view->treeHtml($inspection['correlation']['roots'])->toHtml() !!}</ul>
        @endif
    </section>
</div>
