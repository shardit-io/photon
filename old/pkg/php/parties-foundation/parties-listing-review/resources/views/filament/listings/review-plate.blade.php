@php
    $actionText = $reviewsCount > 0
        ? sprintf('%s • %d', number_format((float) $averageRating, 2), $reviewsCount)
        : $actionLabel;
@endphp

@include('parties::filament.components.extension-plate', [
    'title' => 'Отзывы',
    'statusLabel' => $statusLabel,
    'actionLabel' => $actionText,
    'url' => $url,
    'isReady' => $isReady,
    'unavailableLabel' => 'Недоступно',
    'unavailableHint' => 'Сначала сохрани объявление',
])
