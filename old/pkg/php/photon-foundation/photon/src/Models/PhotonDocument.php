<?php

namespace Init\Photon\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class PhotonDocument extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'photon_documents';
    protected $primaryKey = 'uuid';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'uuid',
        'document_key',
        'locale',
        'name',
        'route',
        'document',
    ];

    protected function casts(): array
    {
        return [
            'document' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            if (blank($document->uuid)) {
                $document->uuid = (string) Str::uuid();
            }
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(
            (string) config('photon.asset_collection', 'photon-assets'),
        )->useDisk(
            (string) config('photon.asset_disk', config('filesystems.default')),
        );
    }
}
