<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Seo\Filament\Cluster\Resources\SeoPages\SeoPageResource;

class CreateSeoPage extends CreateRecord
{
    protected static string $resource = SeoPageResource::class;
}
