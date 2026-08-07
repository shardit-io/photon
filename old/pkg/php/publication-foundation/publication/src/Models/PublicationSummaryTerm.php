<?php

declare(strict_types=1);

namespace Init\Publication\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\Photon\VersionedState\ReadOnlyProjection;
use Init\Taxonomy\Models\TaxonomyTerm;

class PublicationSummaryTerm extends Model
{
    use ReadOnlyProjection;

    public const KIND_CATEGORY = 'category';

    public const KIND_TAG = 'tag';

    protected $table = 'publication_summary_terms';

    protected $guarded = [];

    public function summary(): BelongsTo
    {
        return $this->belongsTo(PublicationSummary::class, 'publication_id', 'publication_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'taxonomy_term_id');
    }
}
