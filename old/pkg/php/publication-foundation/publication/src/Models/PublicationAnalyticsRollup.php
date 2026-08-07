<?php

declare(strict_types=1);

namespace Init\Publication\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class PublicationAnalyticsRollup extends Model
{
    use ReadOnlyProjection;

    protected $table = 'publication_analytics_rollups';

    protected $primaryKey = 'scope';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'draft_count' => 'integer',
        'published_count' => 'integer',
        'archived_count' => 'integer',
        'last_processed_append_order' => 'integer',
    ];
}
