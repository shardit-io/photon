@php
    /** @var \Init\Parties\Models\Party|null $party */
    /** @var \Init\Parties\Listing\Models\PartyListing|null $listing */

    $exists = filled($listing);
    $isReady = filled($party?->getKey());
    $statusLabel = $listing?->status?->getLabel() ?? 'Не создан';
    $actionLabel = $exists ? 'Открыть объявление' : 'Создать объявление';
@endphp

@include('parties::filament.components.extension-plate', [
    'title' => 'Объявление',
    'statusLabel' => $statusLabel,
    'actionLabel' => $actionLabel,
    'url' => $url,
    'isReady' => $isReady,
])
