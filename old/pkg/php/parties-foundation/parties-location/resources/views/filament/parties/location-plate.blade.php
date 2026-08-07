@php
    /** @var \Init\Parties\Models\PartyAddress|null $address */
    /** @var \Init\Locations\Models\Location|null $location */

    $isReady = filled($address?->getKey()) && filled($address?->party_id);
    $statusLabel = $location?->name ?? 'Не привязана';
    $actionLabel = $location
        ? implode(' · ', array_filter([$metaLabel, 'Открыть привязку']))
        : 'Настроить привязку';
@endphp

@include('parties::filament.components.extension-plate', [
    'title' => 'Локация',
    'statusLabel' => $statusLabel,
    'actionLabel' => $actionLabel,
    'url' => $url,
    'isReady' => $isReady,
])
