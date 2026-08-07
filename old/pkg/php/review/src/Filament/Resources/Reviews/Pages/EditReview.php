<?php

namespace Init\Review\Filament\Resources\Reviews\Pages;

use Filament\Resources\Pages\EditRecord;
use Init\Review\Filament\Resources\Reviews\ReviewResource;

class EditReview extends EditRecord
{
    protected static string $resource = ReviewResource::class;
}
