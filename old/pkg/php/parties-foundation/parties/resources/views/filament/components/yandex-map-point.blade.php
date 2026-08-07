@php
    $statePath = $getStatePath();
    $stateEntangleExpression = $applyStateBindingModifiers("\$entangle('{$statePath}')");

    $absoluteStatePath = $getStatePath();
    $baseStatePath = str($absoluteStatePath)->contains('.')
        ? (string) str($absoluteStatePath)->beforeLast('.')
        : null;

    $latitudeField = $getLatitudeField();
    $longitudeField = $getLongitudeField();

    $latitudeStatePath = filled($latitudeField)
        ? ($baseStatePath ? "{$baseStatePath}.{$latitudeField}" : $latitudeField)
        : null;

    $longitudeStatePath = filled($longitudeField)
        ? ($baseStatePath ? "{$baseStatePath}.{$longitudeField}" : $longitudeField)
        : null;

    $latitudeEntangleExpression = filled($latitudeStatePath)
        ? $applyStateBindingModifiers("\$entangle('{$latitudeStatePath}')")
        : null;

    $longitudeEntangleExpression = filled($longitudeStatePath)
        ? $applyStateBindingModifiers("\$entangle('{$longitudeStatePath}')")
        : null;

    $initialLatitude = filled($latitudeField) ? $get($latitudeField) : null;
    $initialLongitude = filled($longitudeField) ? $get($longitudeField) : null;

    $latitudeBindingExpression = filled($latitudeEntangleExpression)
        ? '$wire.' . $latitudeEntangleExpression
        : \Illuminate\Support\Js::from($initialLatitude);

    $longitudeBindingExpression = filled($longitudeEntangleExpression)
        ? '$wire.' . $longitudeEntangleExpression
        : \Illuminate\Support\Js::from($initialLongitude);

    $apiKey = env('YANDEX_API_KEY');
@endphp

<x-dynamic-component
    :component="$getFieldWrapperView()"
    :field="$field"
>
    <div
        wire:ignore
        wire:key="yandex-map-point-{{ $getId() }}"
        x-load
        x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('yandex-map-point', 'init/parties') }}"
        x-data="yandexMapPoint({
            apiKey: @js($apiKey),
            lang: @js($getLang() ?? 'ru_RU'),
            zoom: @js($getDefaultZoom()),
            state: $wire.{{ $stateEntangleExpression }},
            inputDebounce: @js($getInputDebounce() ?? 400),
            defaultLatitude: @js($getDefaultLatitude()),
            defaultLongitude: @js($getDefaultLongitude()),
            latitude: {!! $latitudeBindingExpression !!},
            longitude: {!! $longitudeBindingExpression !!},
            mapEl: $refs.map,
        })"
        x-init="init()"
        {{ $getExtraAttributeBag() }}
    >
        <div
            x-ref="map"
            class="w-full rounded-lg border border-gray-200"
            style="height: {{ $getHeight() ?? '380px' }};"
        ></div>

        <div
            x-show="errorMessage"
            x-text="errorMessage"
            class="mt-2 text-sm text-danger-600"
        ></div>
    </div>
</x-dynamic-component>
