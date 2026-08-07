<?php

declare(strict_types=1);

namespace Init\PublicationVectorIndexing\Models;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class PublicationSearchDocument extends Model
{
    use ReadOnlyProjection;

    protected $table = 'publication_search_documents';

    protected $guarded = [];

    protected $primaryKey = 'publication_id';

    public $incrementing = false;

    protected $keyType = 'string';
}
