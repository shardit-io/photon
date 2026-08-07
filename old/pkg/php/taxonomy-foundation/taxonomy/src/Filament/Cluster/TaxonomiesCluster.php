<?php

namespace Init\Taxonomy\Filament\Cluster;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class TaxonomiesCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $navigationLabel = 'Таксономии';

    protected static ?string $title = 'Таксономии';

    // protected static string|UnitEnum|null $navigationGroup = 'Справочники';
}
