<?php

namespace Init\Seo\Filament\Cluster;

use Filament\Clusters\Cluster;

class SeoCluster extends Cluster
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'SEO';

    protected static ?string $title = 'SEO';
}
