@include('parties::filament.components.extension-plate', [
    'title' => $title,
    'statusLabel' => $statusLabel,
    'actionLabel' => $actionLabel,
    'url' => $url,
    'isReady' => $isReady,
    'unavailableLabel' => 'Недоступно',
    'unavailableHint' => 'Сначала сохрани объявление',
])
