<?php

namespace Init\Core\Filament;

final class FilamentSettings
{
    public static function getResourceSort(string $resourceClass, int $defaultSort = 9999, string|null $panel = null): int
    {
        $panel = $panel ?? config('core-filament.default_panel_id');

        /**
         * @var array<string, array<string>>
         */
        $navigationSort = config('core-filament.navigation_sort');
        if (empty($navigationSort) || !isset($navigationSort[$panel])) {
            return $defaultSort;
        }

        $index = array_search($resourceClass, $navigationSort[$panel]);
        if ($index === false) {
            return $defaultSort;
        }

        return $index;
    }
}
