<?php

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Init\Photon\Profiles\Exceptions\ProfileRevisionReadonlyException;
use Init\Photon\Profiles\Support\ReadOnlyWebsiteProfileRevisionQueryBuilder;

class WebsiteProfileRevision extends Model
{
    use HasUuids;

    protected $table = 'photon_profile_revisions';

    protected $fillable = [
        'profile_id',
        'branch_name',
        'parents',
        'message',
        'actor',
        'change_summary',
        'tree_hash',
        'tree',
    ];

    protected $casts = [
        'parents' => 'array',
        'actor' => 'array',
        'change_summary' => 'array',
        'tree' => 'array',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(WebsiteProfile::class, 'profile_id');
    }

    protected function newBaseQueryBuilder(): BaseQueryBuilder
    {
        $connection = $this->getConnection();

        return new ReadOnlyWebsiteProfileRevisionQueryBuilder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
            static::class,
        );
    }

    public function save(array $options = []): bool
    {
        throw $this->readonlyException('save');
    }

    public function delete(): ?bool
    {
        throw $this->readonlyException('delete');
    }

    public function forceSave(array $options = []): bool
    {
        throw $this->readonlyException('forceSave');
    }

    public function forceDelete(): ?bool
    {
        throw $this->readonlyException('forceDelete');
    }

    private function readonlyException(string $operation): ProfileRevisionReadonlyException
    {
        return new ProfileRevisionReadonlyException(sprintf(
            'WebsiteProfileRevision is read-only during the Profile DAG transition; [%s] is forbidden.',
            $operation,
        ));
    }
}
