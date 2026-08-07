<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class TemporaryUpload extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'temporary_uploads';
    protected $primaryKey = 'uuid';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'uuid',
        'context',
        'metadata',
        'original_file_name',
        'mime_type',
        'size',
        'width',
        'height',
        'expires_at',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection($this->collectionName())
            ->singleFile()
            ->useDisk((string) config('spatie-medialibrary-temporary-uploads.disk', config('filesystems.default')));
    }

    public function collectionName(): string
    {
        return (string) config('spatie-medialibrary-temporary-uploads.collection', 'temporary-uploads');
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function uploadedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }
}
