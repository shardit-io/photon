<?php

namespace Init\Review\Filament\Resources\Reviews\Pages;

use Filament\Resources\Pages\CreateRecord;
use Init\Review\Filament\Resources\Reviews\ReviewResource;

class CreateReview extends CreateRecord
{
    protected static string $resource = ReviewResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['subject_type'] = $data['subject_type'] ?? request()->query('subject_type');
        $data['subject_id'] = $data['subject_id'] ?? request()->query('subject_id');

        return $data;
    }
}
