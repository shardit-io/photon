<?php

namespace Init\Core\Filament;

use Filament\Facades\Filament;
use Filament\Resources\Resource as FilamentResource;

abstract class Resource extends FilamentResource
{
    protected static int $defaultNavigationSort = 9999;
    public static function getNavigationSort(): int
    {
        $panelId = Filament::getCurrentPanel()?->getId() ?? 'admin';

        return FilamentSettings::getResourceSort(static::class, static::$defaultNavigationSort, $panelId);
    }
}
