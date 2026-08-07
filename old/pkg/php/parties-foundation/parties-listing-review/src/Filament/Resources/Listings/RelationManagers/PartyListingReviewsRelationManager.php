<?php

namespace Init\Parties\Listing\Review\Filament\Resources\Listings\RelationManagers;

use Init\Parties\Listing\Models\PartyListing;
use Init\Review\Filament\Resources\Reviews\RelationManagers\ReviewsRelationManager;

class PartyListingReviewsRelationManager extends ReviewsRelationManager
{
    protected static function getSubjectType(): string
    {
        return PartyListing::class;
    }
}
