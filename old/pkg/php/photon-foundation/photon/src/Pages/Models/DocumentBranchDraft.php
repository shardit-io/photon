<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ReadOnlyProjection;

/**
 * Profile-workspace per-branch page draft projection (A1/P3).
 *
 * The event-sourced Document aggregate keeps a single draft per aggregate in
 * DocumentView.draft_payload, which is correct for the default workspace's one
 * editing scope. The profile workspace edits the same page on N branches at
 * once, so this projection holds one row per (document_id, scope_id) — the
 * branch scope derived by DocumentBranchDraftStore::scopeId(). Like every read
 * model it is written only by a Projector (DocumentProjector routes scoped
 * DocumentDraftSaved/DocumentDraftDiscarded here); the ReadOnlyProjection trait
 * enforces that at runtime. The published surface stays on DocumentView.
 *
 * @property string $id
 * @property string $document_id
 * @property string $scope_id
 * @property string|null $profile_id
 * @property string|null $branch_name
 * @property array<string, mixed>|null $draft_payload
 * @property int|null $draft_aggregate_version
 * @property string|null $draft_base_event_id
 * @property Carbon|null $draft_stale_since
 * @property array<string, mixed>|null $draft_body_descriptor
 * @property array<string, mixed>|null $published_payload
 * @property int|null $published_aggregate_version
 * @property Carbon|null $published_at
 * @property array<string, mixed>|null $published_body_descriptor
 * @property string $status
 */
final class DocumentBranchDraft extends Model
{
    use ReadOnlyProjection;

    public $timestamps = false;

    protected $table = 'photon_document_branch_drafts';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'draft_body_descriptor' => 'array',
            'draft_aggregate_version' => 'integer',
            'draft_stale_since' => 'datetime',
            'published_payload' => 'array',
            'published_aggregate_version' => 'integer',
            'published_at' => 'datetime',
            'published_body_descriptor' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $draft): void {
            if (blank($draft->id)) {
                $draft->id = (string) Str::uuid7();
            }
        });
    }
}
