<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as BaseQueryBuilder;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Support\ReadOnlyWebsiteProfileBranchQueryBuilder;

class WebsiteProfileBranch extends Model
{
    use HasUuids;

    protected $table = 'photon_profile_branches';

    protected $fillable = [
        'profile_id',
        'name',
        'head_revision_id',
        'created_from_revision_id',
        'is_main',
        'is_locked',
        'direct_write_policy',
        'created_by',
        'meta',
    ];

    protected $casts = [
        'is_main' => 'boolean',
        'is_locked' => 'boolean',
        'created_by' => 'array',
        'meta' => 'array',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(WebsiteProfile::class, 'profile_id');
    }

    protected function newBaseQueryBuilder(): BaseQueryBuilder
    {
        $connection = $this->getConnection();

        return new ReadOnlyWebsiteProfileBranchQueryBuilder(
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

    private function readonlyException(string $operation): ProfileBranchDirectWritesForbiddenException
    {
        return new ProfileBranchDirectWritesForbiddenException(sprintf(
            'WebsiteProfileBranch is read-only during the Profile DAG transition; [%s] is forbidden.',
            $operation,
        ));
    }
}
