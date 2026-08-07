<?php

namespace Init\PublicationReview\Filament\Resources\Publications\RelationManagers;

use Init\Publication\Models\Publication;
use Init\Review\Filament\Resources\Reviews\RelationManagers\ReviewsRelationManager;

class PublicationReviewsRelationManager extends ReviewsRelationManager
{
    protected static function getSubjectType(): string
    {
        return Publication::class;
    }
}
