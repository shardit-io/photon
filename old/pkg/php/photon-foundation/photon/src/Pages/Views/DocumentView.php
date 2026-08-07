<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Views;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

/**
 * @property string $id
 * @property string $page_key
 * @property string $route
 * @property string $name
 * @property int|null $aggregate_version
 * @property string|null $body_ref_id
 * @property string|null $body_aggregate_id
 * @property array<string, mixed>|null $document_payload
 * @property array<string, mixed>|null $current_payload
 * @property array<string, mixed>|null $draft_payload
 * @property array<string, mixed>|null $release_payload
 * @property array<string, mixed>|null $current_body_descriptor
 * @property array<string, mixed>|null $draft_body_descriptor
 * @property int|null $draft_aggregate_version
 * @property int|null $release_aggregate_version
 * @property string|null $draft_base_event_id
 * @property string $status
 */
final class DocumentView extends Model
{
    use ReadOnlyProjection;

    protected $table = 'photon_document_views';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'document_payload' => 'array',
            'current_payload' => 'array',
            'draft_payload' => 'array',
            'release_payload' => 'array',
            'current_body_descriptor' => 'array',
            'draft_body_descriptor' => 'array',
            'aggregate_version' => 'integer',
            'draft_aggregate_version' => 'integer',
            'release_aggregate_version' => 'integer',
            'draft_stale_since' => 'datetime',
        ];
    }
}
