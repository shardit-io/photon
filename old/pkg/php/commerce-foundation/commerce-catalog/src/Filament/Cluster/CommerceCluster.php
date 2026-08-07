<?php

namespace Init\Commerce\Catalog\Filament\Cluster;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class CommerceCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $navigationLabel = 'Коммерция';

    protected static ?string $title = 'Коммерция';
}
