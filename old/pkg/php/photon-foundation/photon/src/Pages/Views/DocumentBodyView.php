<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Views;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

/**
 * @property array<string, mixed>|null $locale_snapshots
 * @property mixed $created_at
 */
final class DocumentBodyView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_document_body_views';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'locale_snapshots' => 'array',
        ];
    }
}
